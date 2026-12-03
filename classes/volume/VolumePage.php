<?php

/**
 * @file classes/volume/VolumePage.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class VolumePage
 * @ingroup plugins_generic_ompCollectionManager
 * @brief Everything the volume page shows, assembled once for the author's
 *        page and the editors' preview so the two cannot drift.
 */

namespace APP\plugins\generic\ompCollectionManager\classes\volume;

use APP\core\Application;
use APP\plugins\generic\ompCollectionManager\classes\Correspondents;
use APP\facades\Repo;
use APP\plugins\generic\ompCollectionManager\classes\ChapterRow;
use APP\plugins\generic\ompCollectionManager\classes\Proposal;
use APP\plugins\generic\ompCollectionManager\classes\VolumeOverview;
use APP\plugins\generic\ompCollectionManager\OmpCollectionManagerPlugin;
use APP\plugins\generic\ompCollectionManager\pages\VolumePageHandler;
use APP\submission\Submission;

class VolumePage
{
    private const KEY = 'plugins.generic.ompCollectionManager.';

    protected VolumeSettingsRepository $settings;

    public function __construct(protected Proposal $proposal)
    {
        $this->settings = new VolumeSettingsRepository();
    }

    public function book(): ?Submission
    {
        return Repo::submission()->get($this->proposal->submissionId);
    }

    /**
     * @param ?ChapterRow $ownChapter the visitor's chapter, null in the preview
     * @param callable(int): string $fileUrl volume file id => download URL
     * @param ?string $chapterUrl the visitor's chapter page
     * @param ?string $calendarUrl .ics download of the timeline
     * @param ?string $chapterWorkflowUrl the visitor's chapter submission, for messages to the editors
     */
    public function build(?ChapterRow $ownChapter, callable $fileUrl, ?string $chapterUrl, ?string $calendarUrl, ?string $chapterWorkflowUrl): array
    {
        $bookId = $this->proposal->submissionId;
        $book = $this->book();
        $publication = $book?->getCurrentPublication();
        $settings = $this->settings->all($bookId);
        $today = date('Y-m-d');
        $milestones = (new MilestoneRepository())->forBook($bookId);
        if ($ownChapter) {
            $milestones = Timeline::personal($milestones, $ownChapter->state?->deadline, __(self::KEY . 'volumePage.ownDeadline'));
        }
        $rows = (new VolumeOverview())->chapters($this->proposal);
        $openRows = array_values(array_filter($rows, fn (ChapterRow $row) => $row->column() !== ChapterRow::COLUMN_CLOSED));

        $columnCounts = [];
        foreach ($openRows as $row) {
            $columnCounts[$row->column()] = ($columnCounts[$row->column()] ?? 0) + 1;
        }

        $announcements = array_map(fn ($a) => [
            'body' => (string) $a->body,
            'date' => substr((string) $a->date_posted, 0, 10),
            'by' => $a->posted_by ? (string) Repo::user()->get((int) $a->posted_by)?->getFullName() : '',
        ], (new AnnouncementRepository())->forBook($bookId));

        $next = Timeline::next($milestones, $today);
        $citation = $this->citation($settings['guidelines.citationStyle'] ?? '', (int) $book?->getData('contextId'));
        $contact = $settings['contact'] ?? '';

        return [
            'bookTitle' => $publication?->getLocalizedFullTitle() ?? '',
            'series' => $this->series($publication),
            'editors' => $this->editors($publication),
            'abstract' => (string) $publication?->getLocalizedData('abstract'),
            'keywords' => $this->keywords($publication),
            'concept' => $this->localized($this->proposal->concept),
            'announcement' => $announcements[0] ?? null,
            'olderAnnouncements' => array_slice($announcements, 1),
            'progress' => $this->visible($settings, 'visibility.progress') ? ProgressCounts::fromColumns($columnCounts) : null,
            'timeline' => array_map(fn ($entry) => [
                'label' => $entry['milestone']->label,
                'display' => $entry['milestone']->display(),
                'state' => $entry['state'],
                'isChapterDeadline' => $entry['milestone']->isChapterDeadline,
                'isOwnDeadline' => $entry['milestone']->isOwnDeadline,
                'volumeDate' => $entry['milestone']->volumeDate,
            ], Timeline::states($milestones, $today)),
            'nextMilestone' => $next ? [
                'label' => $next->label,
                'display' => $next->display(),
                'days' => Timeline::daysUntil($next->date, $today),
                'isOwnDeadline' => $next->isOwnDeadline,
            ] : null,
            'guidelines' => $this->guidelines($settings, $citation),
            'citation' => $citation,
            'citationNotes' => $settings['guidelines.citationNotes'] ?? '',
            'houseStyle' => $settings['guidelines.houseStyle'] ?? '',
            'contact' => $contact,
            'files' => array_map(fn ($file) => [
                'label' => (string) $file->label,
                'url' => $fileUrl((int) $file->volume_file_id),
                'ext' => strtolower(pathinfo((string) $file->original_name, PATHINFO_EXTENSION)),
            ], (new VolumeFileRepository())->forBook($bookId)),
            'toc' => $this->visible($settings, 'visibility.toc') ? array_map(fn (ChapterRow $row) => [
                'number' => $row->number,
                'title' => $row->title,
                'authors' => $this->visible($settings, 'visibility.tocAuthors')
                    ? ($row->authorNames ?: array_filter([$row->authorName]))
                    : [],
            ], $openRows) : null,
            'ownChapter' => $ownChapter ? $this->ownChapter($ownChapter, $chapterUrl) : null,
            'calendarUrl' => $calendarUrl && array_filter($milestones, fn (Milestone $m) => $m->date !== null) ? $calendarUrl : null,
            'messageUrl' => $chapterWorkflowUrl ?: ($this->mailtoCorrespondents() ?? $this->mailto($contact)),
        ];
    }

    protected function ownChapter(ChapterRow $row, ?string $chapterUrl): array
    {
        return [
            'number' => $row->number,
            'title' => $row->title,
            'statusLabel' => __(self::KEY . 'status.' . $row->labelKey(), [
                'round' => $row->review->round,
                'stage' => $row->review->stageKey() ? __(self::KEY . 'stage.' . $row->review->stageKey()) : '',
            ]),
            'tone' => match ($row->column()) {
                ChapterRow::COLUMN_ACCEPTED => 'done',
                ChapterRow::COLUMN_REVIEW => 'review',
                ChapterRow::COLUMN_WRITING => 'writing',
                default => 'invite',
            },
            'deadline' => $row->state?->deadline,
            'daysLeft' => $row->daysLeft(),
            'daysOverdue' => $row->daysLeft() !== null && $row->daysLeft() < 0 ? -$row->daysLeft() : 0,
            'overdue' => $row->isOverdue(),
            'url' => $chapterUrl,
        ];
    }

    /**
     * The picked citation style: a preset, linked to the Zotero style
     * repository, or one uploaded to the press, linked to its download.
     *
     * @return ?array{label: string, csl: string}
     */
    protected function citation(string $key, int $contextId): ?array
    {
        $customId = CitationStyles::customId($key);
        if (!$customId) {
            return CitationStyles::get($key);
        }
        $style = $contextId ? (new CitationStyleRepository())->get($contextId, $customId) : null;

        return $style ? [
            'label' => (string) $style->title,
            'csl' => Application::get()->getRequest()->url(null, OmpCollectionManagerPlugin::PAGE, VolumePageHandler::OP_CITATION_STYLE, [$customId]),
        ] : null;
    }

    /** @return list<array{label: string, value: string}> filled-in guideline fields, in page order */
    protected function guidelines(array $settings, ?array $citation): array
    {
        $guidelines = [];
        foreach (VolumeSettingsRepository::GUIDELINES as $name) {
            $value = trim($settings[$name] ?? '');
            if ($name === 'guidelines.citationStyle') {
                $value = $citation['label'] ?? '';
            }
            if ($value === '') {
                continue;
            }
            $guidelines[] = ['key' => $name, 'label' => __(self::KEY . 'volumePage.' . $name), 'value' => $value];
        }

        return $guidelines;
    }

    protected function visible(array $settings, string $name): bool
    {
        return isset($settings[$name]) ? $settings[$name] === '1' : VolumeSettingsRepository::VISIBILITY[$name];
    }

    /** @return list<array{name: string, affiliation: string}> */
    protected function editors($publication): array
    {
        $editors = [];
        foreach ($publication?->getData('authors') ?? [] as $contributor) {
            if (!method_exists($contributor, 'getIsEditor') || !$contributor->getIsEditor()) {
                continue;
            }
            $editors[] = [
                'name' => (string) $contributor->getFullName(),
                'affiliation' => method_exists($contributor, 'getLocalizedAffiliationNamesAsString')
                    ? (string) $contributor->getLocalizedAffiliationNamesAsString()
                    : '',
            ];
        }

        return $editors;
    }

    protected function series($publication): string
    {
        $seriesId = $publication?->getData('seriesId');
        $series = $seriesId ? Repo::section()->get((int) $seriesId) : null;

        return $series ? (string) $series->getLocalizedTitle() : '';
    }

    protected function keywords($publication): string
    {
        $keywords = $publication?->getLocalizedData('keywords') ?? [];
        $names = [];
        foreach ((array) $keywords as $keyword) {
            $names[] = is_array($keyword) ? (string) ($keyword['name'] ?? '') : (string) $keyword;
        }

        return implode(', ', array_filter($names));
    }

    /** @param array<string, string> $values */
    protected function localized(array $values): string
    {
        $locale = \PKP\facades\Locale::getLocale();

        return (string) ($values[$locale] ?? reset($values) ?: '');
    }

    /** "Message the editors": everyone on the book's correspondence list. */
    protected function mailtoCorrespondents(): ?string
    {
        $emails = array_column((new Correspondents())->forBook($this->proposal->submissionId), 'email');

        return $emails ? 'mailto:' . implode(',', array_map(fn ($e) => str_replace('%40', '@', rawurlencode($e)), $emails)) : null;
    }

    protected function mailto(string $contact): ?string
    {
        return preg_match('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', $contact, $m) ? 'mailto:' . $m[0] : null;
    }
}
