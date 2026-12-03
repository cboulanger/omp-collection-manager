<?php

/**
 * @file dev/LifecycleFixture.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class LifecycleFixture
 *
 * @brief Development-only demo data: proposals in every proposal phase and an
 *        edited volume whose chapters each sit in a different lifecycle stage.
 *
 * Loaded by dev/devSetup.php (`php tools/devSetup.php fixtures [--reset]`).
 * Never used in production; excluded from release packages via .gitattributes.
 *
 * The fixture goes through the plugin's own code where it exists
 * (ProposalRepository, ProposalWorkflow::accept() → ChapterMaterializer,
 * ChapterSubmissionSpawner for the first upload, ChapterRollUp) and writes the
 * remaining state (contribution states, review rounds on the chapter
 * submissions, review assignments, email log) directly, because core does
 * those through HTTP requests.
 * All dates are relative to "now", so deadlines and overdue reviews stay
 * meaningful whenever the fixture is (re)loaded.
 */

namespace APP\plugins\generic\ompCollectionManager\dev;

use APP\core\Application;
use APP\decision\Decision;
use APP\facades\Repo;
use APP\plugins\generic\ompCollectionManager\classes\ChapterRollUp;
use APP\plugins\generic\ompCollectionManager\classes\ChapterState;
use APP\plugins\generic\ompCollectionManager\classes\ChapterStateRepository;
use APP\plugins\generic\ompCollectionManager\classes\ChapterSubmissionRepository;
use APP\plugins\generic\ompCollectionManager\classes\ChapterSubmissionSpawner;
use APP\plugins\generic\ompCollectionManager\classes\ChapterUserRepository;
use APP\plugins\generic\ompCollectionManager\classes\EmailLogRepository;
use APP\plugins\generic\ompCollectionManager\classes\Phase;
use APP\plugins\generic\ompCollectionManager\classes\ProposalRepository;
use APP\plugins\generic\ompCollectionManager\classes\ProposalWorkflow;
use APP\plugins\generic\ompCollectionManager\classes\volume\AnnouncementRepository;
use APP\plugins\generic\ompCollectionManager\classes\volume\Milestone;
use APP\plugins\generic\ompCollectionManager\classes\volume\MilestoneRepository;
use APP\plugins\generic\ompCollectionManager\classes\volume\VolumeFileRepository;
use APP\plugins\generic\ompCollectionManager\classes\volume\VolumeSettingsRepository;
use APP\plugins\generic\ompCollectionManager\classes\VolumeOverview;
use APP\plugins\generic\ompCollectionManager\mailables\ChapterInvitation;
use APP\plugins\generic\ompCollectionManager\OcmSchemaMigration;
use APP\submission\Submission;
use Illuminate\Support\Facades\DB;
use PKP\author\contributorRole\ContributorRole;
use PKP\author\contributorRole\ContributorRoleIdentifier;
use PKP\context\Context;
use PKP\core\Core;
use PKP\core\PKPApplication;
use PKP\db\DAORegistry;
use PKP\security\Role;
use PKP\security\Validation;
use PKP\submission\reviewAssignment\ReviewAssignment;
use PKP\submission\reviewRound\ReviewRound;
use PKP\submission\SubmissionComment;
use PKP\submissionFile\SubmissionFile;
use PKP\userGroup\relationships\UserUserGroup;
use PKP\userGroup\UserGroup;
use RuntimeException;

class LifecycleFixture
{
    /** Plugin setting (per press) holding the IDs of the fixture submissions. */
    public const SETTING_SUBMISSIONS = 'fixtureSubmissionIds';

    /** Password of every account the fixture creates. */
    public const PASSWORD = 'ompfixture';

    /** Prefix of every fixture e-mail address and username. */
    public const PREFIX = 'fx';

    /** Username of the volume editor of every fixture volume. */
    public const VOLUME_EDITOR = 'fxvoled';

    /** Lifecycle stages of the chapters in the collection volume, in book order. */
    public const STAGE_INVITED = 'invited';
    public const STAGE_LINK_OPENED = 'link_opened';
    public const STAGE_REGISTERED = 'registered';
    public const STAGE_DECLINED = 'declined';
    public const STAGE_WRITING = 'writing';
    public const STAGE_OVERDUE = 'overdue';
    public const STAGE_DELIVERED = 'delivered';
    public const STAGE_INTERNAL_REVIEW = 'internal_review';
    public const STAGE_UNDER_REVIEW = 'under_review';
    public const STAGE_REVISIONS_REQUESTED = 'revisions_requested';
    public const STAGE_REVISION_SUBMITTED = 'revision_submitted';
    public const STAGE_ACCEPTED = 'accepted';
    public const STAGE_WITHDRAWN = 'withdrawn';

    protected Context $context;
    protected ProposalRepository $proposals;
    protected ChapterStateRepository $states;
    protected ChapterUserRepository $chapterUsers;
    protected EmailLogRepository $emailLog;

    /** @var array<string,int> username => user id */
    protected array $users = [];

    /** @var array<int, array<string,string>> rows of the summary table */
    protected array $summary = [];

    /** @var int[] */
    protected array $submissionIds = [];

    public function __construct(Context $context)
    {
        $this->context = $context;
        $this->proposals = new ProposalRepository();
        $this->states = new ChapterStateRepository();
        $this->chapterUsers = new ChapterUserRepository();
        $this->emailLog = new EmailLogRepository();
    }

    /**
     * Stage definitions for the collection volume: chapter title, author and
     * the lifecycle stage the chapter is put into.
     *
     * @return array<int, array{stage: string, label: string, title: string, author: string, account: bool}>
     */
    public static function collectionChapters(): array
    {
        return [
            ['stage' => self::STAGE_INVITED, 'label' => 'Invited, link not opened yet', 'title' => 'Rivers as Persons: The Whanganui Settlement Revisited', 'author' => 'Aroha Ngata', 'account' => false],
            ['stage' => self::STAGE_LINK_OPENED, 'label' => 'Link opened, no account yet', 'title' => 'Constitutional Rights of Nature in Ecuador', 'author' => 'Lucía Benítez', 'account' => false],
            ['stage' => self::STAGE_REGISTERED, 'label' => 'Account created, not started', 'title' => 'Standing for Ecosystems in US Federal Courts', 'author' => 'Mark Holloway', 'account' => true],
            ['stage' => self::STAGE_DECLINED, 'label' => 'Invitation declined', 'title' => 'Legal Personhood for Glaciers', 'author' => 'Ingrid Solberg', 'account' => false],
            ['stage' => self::STAGE_WRITING, 'label' => 'Writing, deadline approaching (reminder sent)', 'title' => 'The Atrato River Judgment and Its Aftermath', 'author' => 'Camilo Restrepo', 'account' => true],
            ['stage' => self::STAGE_OVERDUE, 'label' => 'Overdue (two overdue reminders sent)', 'title' => 'Guardianship Bodies and Their Discontents', 'author' => 'Priya Raman', 'account' => true],
            ['stage' => self::STAGE_DELIVERED, 'label' => 'First version uploaded, waiting for the editors', 'title' => 'Animals, Rivers, Corporations: A Genealogy of Legal Persons', 'author' => 'Thomas Brenner', 'account' => true],
            ['stage' => self::STAGE_INTERNAL_REVIEW, 'label' => 'Internal review by the volume editors', 'title' => 'Indigenous Ontologies in State Law', 'author' => 'Mere Tapsell', 'account' => true],
            ['stage' => self::STAGE_UNDER_REVIEW, 'label' => 'External review, round 1, one review in', 'title' => 'Ecological Integrity as a Legal Standard', 'author' => 'Hanna Lindgren', 'account' => true],
            ['stage' => self::STAGE_REVISIONS_REQUESTED, 'label' => 'Revisions requested after round 1', 'title' => 'Enforcement Gaps in Rights-of-Nature Regimes', 'author' => 'Daniel Okafor', 'account' => true],
            ['stage' => self::STAGE_REVISION_SUBMITTED, 'label' => 'Revision uploaded, decision due', 'title' => 'The Mar Menor Law: Spain’s First Ecosystem Person', 'author' => 'Elena Quiroga', 'account' => true],
            ['stage' => self::STAGE_ACCEPTED, 'label' => 'Chapter accepted', 'title' => 'Comparative Introduction: Why Rivers, Why Now', 'author' => 'Sophie Laurent', 'account' => true],
            ['stage' => self::STAGE_WITHDRAWN, 'label' => 'Withdrawn by the author after committing', 'title' => 'Climate Litigation and Future Generations', 'author' => 'Jonas Weber', 'account' => true],
        ];
    }

    public function load(): void
    {
        $existing = DB::table('submissions')->whereIn('submission_id', $this->getStoredSubmissionIds())->exists();
        if ($existing) {
            throw new RuntimeException('Fixture data already exists. Run `php tools/devSetup.php fixtures --reset` to replace it.');
        }

        $this->ensureStaffUsers();

        $this->createProposalOnly();
        $this->createProposalUnderReview();
        $this->createProposalAwaitingDecision();
        $this->createCollectionVolume();
        $this->createCompletedVolume();
    }

    public function reset(): void
    {
        foreach ($this->getStoredSubmissionIds() as $submissionId) {
            $this->deleteSubmission($submissionId);
        }
        $this->storeSubmissionIds([]);
    }

    /** @return array<int, array<string,string>> */
    public function getSummary(): array
    {
        return $this->summary;
    }

    // ------------------------------------------------------------------
    // Proposals in the proposal phases
    // ------------------------------------------------------------------

    protected function createProposalOnly(): void
    {
        $submissionId = $this->createBook(
            'Courts and Climate: A Comparative Handbook',
            'A handbook on climate litigation before apex courts, organised by jurisdiction.',
            WORKFLOW_STAGE_ID_SUBMISSION
        );
        $proposal = $this->createProposal($submissionId, 'Proposal submitted, no review yet', [
            ['Germany: The Neubauer Decision', 'Hannah Vogt'],
            ['Netherlands: Urgenda and After', 'Pieter de Wit'],
            ['Colombia: Future Generations v. Ministry of Environment', 'Andrea Gómez'],
            ['India: The Ridhima Pandey Petition', 'Arjun Mehta'],
        ], 60);
        $this->proposals->markSubmitted($proposal);

        $this->addSummary('Proposal', 'Courts and Climate', Phase::PROPOSAL, 'Proposal submitted, no review yet', '—');
    }

    protected function createProposalUnderReview(): void
    {
        $submissionId = $this->createBook(
            'Property After Ownership',
            'Explores commons, stewardship and fiduciary models that challenge private ownership.',
            WORKFLOW_STAGE_ID_INTERNAL_REVIEW
        );
        $proposal = $this->createProposal($submissionId, 'Outline under proposal review', [
            ['Commons Without Tragedy', 'Elinor Park'],
            ['Stewardship Duties in Land Law', 'Rafael Moreno'],
            ['Fiduciary Ownership of Natural Resources', 'Grace Achieng'],
        ], 90);
        $this->proposals->markSubmitted($proposal);
        $this->proposals->setPhase($proposal, Phase::REVIEW);

        // Sample chapter attached to the first proposed chapter (decision #3).
        $chapters = $this->proposals->getChapters($proposal->id);
        $sampleId = $this->addFile($submissionId, 'Commons Without Tragedy (sample chapter)', SubmissionFile::SUBMISSION_FILE_SUBMISSION, 'Elinor Park');
        DB::table('ocm_proposed_chapters')->where('proposed_chapter_id', $chapters[0]->id)->update(['sample_file_id' => $sampleId]);

        // Book-level proposal review: chapter_id stays NULL.
        $roundId = $this->createReviewRound($submissionId, WORKFLOW_STAGE_ID_INTERNAL_REVIEW, 1, ReviewRound::REVIEW_ROUND_STATUS_PENDING_REVIEWS);
        $this->assignReviewer($submissionId, $roundId, WORKFLOW_STAGE_ID_INTERNAL_REVIEW, 1, 'reviewer', 'accepted');
        $this->assignReviewer($submissionId, $roundId, WORKFLOW_STAGE_ID_INTERNAL_REVIEW, 1, self::PREFIX . 'reviewer2', 'awaiting');

        $this->addSummary('Proposal', 'Property After Ownership', Phase::REVIEW, 'Outline under proposal review (2 reviewers, none done)', '—');
    }

    protected function createProposalAwaitingDecision(): void
    {
        $submissionId = $this->createBook(
            'Transitional Justice and the Environment',
            'How truth commissions and reparations programmes address environmental harm.',
            WORKFLOW_STAGE_ID_INTERNAL_REVIEW
        );
        $proposal = $this->createProposal($submissionId, 'Reviews complete, awaiting decision', [
            ['Ecocide Before Truth Commissions', 'Mariana Silva'],
            ['Reparations for Land Dispossession', 'Kwame Mensah'],
            ['Memory, Landscape and Law', 'Ana Kovač'],
        ], 120);
        $this->proposals->markSubmitted($proposal);
        $this->proposals->setPhase($proposal, Phase::REVIEW);
        $this->proposals->setPhase($proposal, Phase::DECISION);

        $roundId = $this->createReviewRound($submissionId, WORKFLOW_STAGE_ID_INTERNAL_REVIEW, 1, ReviewRound::REVIEW_ROUND_STATUS_REVIEWS_COMPLETED);
        $this->assignReviewer($submissionId, $roundId, WORKFLOW_STAGE_ID_INTERNAL_REVIEW, 1, 'reviewer', 'completed');
        $this->assignReviewer($submissionId, $roundId, WORKFLOW_STAGE_ID_INTERNAL_REVIEW, 1, self::PREFIX . 'reviewer2', 'completed');

        $this->addSummary('Proposal', 'Transitional Justice and the Environment', Phase::DECISION, 'Both proposal reviews in, decision pending', '—');
    }

    // ------------------------------------------------------------------
    // Accepted volumes
    // ------------------------------------------------------------------

    protected function createCollectionVolume(): void
    {
        $definitions = self::collectionChapters();

        // Authors who will have an account exist before acceptance, so the
        // materializer links them silently by e-mail (decision #4).
        foreach ($definitions as $index => $definition) {
            if ($definition['account']) {
                $this->ensureUser($this->authorUsername($index), $definition['author'], Role::ROLE_ID_AUTHOR);
            }
        }

        $submissionId = $this->createBook(
            'Rivers, Rights and Rules: Environmental Personhood in Comparative Law',
            'An edited volume on legal personhood for rivers, forests and ecosystems.',
            WORKFLOW_STAGE_ID_SUBMISSION
        );
        $proposedChapters = [];
        foreach ($definitions as $index => $definition) {
            $proposedChapters[] = [$definition['title'], $definition['author'], $this->authorEmail($index)];
        }
        $proposal = $this->createProposal($submissionId, 'Chapter collection in progress', $proposedChapters, 45);
        $this->proposals->markSubmitted($proposal);
        $this->proposals->setPhase($proposal, Phase::REVIEW);
        $this->proposals->setPhase($proposal, Phase::DECISION);

        $result = (new ProposalWorkflow())->accept($proposal, $this->users['admin'], 'Strong outline; proceed with all chapters.');
        $this->backdate('ocm_proposals', 'proposal_id', $proposal->id, ['date_decided' => -40]);

        $overview = new VolumeOverview();
        foreach ($result['chapters'] as $index => $chapterId) {
            $definition = $definitions[$index];
            $this->applyStage($submissionId, $chapterId, $index, $definition);
            $row = $overview->forChapter($chapterId);
            $this->addSummary(
                'Chapter ' . ($index + 1),
                $definition['title'],
                $row ? $row->column() . ' / ' . $row->labelKey() : '?',
                $definition['label'],
                $this->loginHint($chapterId, $index, $definition)
            );
        }

        $this->createVolumePage($submissionId, $this->proposals->getById($proposal->id)->deadlineDefault);
    }

    /**
     * What the volume editors keep on the volume page: timeline, guidelines,
     * a download and an announcement.
     */
    protected function createVolumePage(int $submissionId, ?string $chapterDeadline): void
    {
        (new MilestoneRepository())->replace($submissionId, [
            new Milestone(null, 0, 'Proposal accepted, invitations sent', $this->date(-40, 'Y-m-d'), null, false),
            new Milestone(null, 1, 'First drafts due', $chapterDeadline, null, $chapterDeadline !== null),
            new Milestone(null, 2, 'Reviews returned to the authors (approx.)', $this->date(100, 'Y-m-d'), null, false),
            new Milestone(null, 3, 'Revised chapters due', $this->date(150, 'Y-m-d'), null, false),
            new Milestone(null, 4, 'Final manuscripts, copyediting begins', $this->date(200, 'Y-m-d'), null, false),
            new Milestone(null, 5, 'Planned publication', null, 'Autumn ' . $this->date(300, 'Y'), false),
        ]);
        (new VolumeSettingsRepository())->saveMany($submissionId, [
            'guidelines.length' => '8,000–10,000 words including notes and references',
            'guidelines.language' => 'English (British spelling)',
            'guidelines.citationStyle' => 'chicago-notes',
            'guidelines.citationNotes' => 'Full references in footnotes on first mention, short form afterwards. No separate bibliography.',
            'guidelines.abstract' => 'Abstract of at most 150 words, 4–6 keywords',
            'guidelines.fileFormat' => '.docx, using the volume template',
            'guidelines.figures' => '300 dpi, as separate files; you clear the reproduction rights',
            'guidelines.licence' => 'Open access, CC BY 4.0',
            'guidelines.review' => 'Internal review by the volume editors, then double-blind external review',
            'guidelines.houseStyle' => "Cite court decisions with their neutral citation where one exists.\nGive the original title of non-English sources, followed by an English translation in square brackets.\nUse gender-inclusive language.",
            'contact' => 'Editorial assistant: Sam Doe, editorial@example.org',
        ]);
        $fileId = app()->get('file')->addFromString(
            "Style sheet for Rivers, Rights and Rules\n\n1. Headings: at most three levels.\n2. Quotations over 40 words are set as block quotes.\n",
            'contexts/' . $this->context->getId() . '/ocm/volumes/' . $submissionId . '/' . uniqid() . '.txt',
            'text/plain'
        );
        (new VolumeFileRepository())->add($submissionId, $fileId, 'Style sheet', 'style-sheet.txt', $this->users[self::VOLUME_EDITOR]);
        $announcements = new AnnouncementRepository();
        $id = $announcements->post($submissionId, 'Welcome to the volume! All guidelines and dates are collected on this page.', $this->users[self::VOLUME_EDITOR]);
        $this->backdate('ocm_volume_announcements', 'announcement_id', $id, ['date_posted' => -38]);
        $id = $announcements->post($submissionId, "We will hold an online authors' workshop in about two months. Details follow by email.\nPlease use the style sheet below for headings and quotations.", $this->users[self::VOLUME_EDITOR]);
        $this->backdate('ocm_volume_announcements', 'announcement_id', $id, ['date_posted' => -3]);
    }

    protected function createCompletedVolume(): void
    {
        $titles = [
            ['Ombudspersons in Comparative Perspective', 'Laila Haddad'],
            ['Parliamentary Ombudsmen in the Nordic States', 'Erik Lindqvist'],
        ];
        foreach ($titles as $index => [$title, $author]) {
            $this->ensureUser($this->authorUsername(100 + $index), $author, Role::ROLE_ID_AUTHOR);
        }

        $submissionId = $this->createBook(
            'Watching the Watchers: Ombuds Institutions Worldwide',
            'All chapters accepted and brought into the book; ready for the core OMP workflow.',
            WORKFLOW_STAGE_ID_SUBMISSION
        );
        $chapters = [];
        foreach ($titles as $index => [$title, $author]) {
            $chapters[] = [$title, $author, $this->authorEmail(100 + $index)];
        }
        $proposal = $this->createProposal($submissionId, 'All chapters accepted', $chapters, -10);
        $this->proposals->markSubmitted($proposal);
        $this->proposals->setPhase($proposal, Phase::DECISION);
        $result = (new ProposalWorkflow())->accept($proposal, $this->users['admin'], 'Accepted.');

        foreach ($result['chapters'] as $index => $chapterId) {
            $this->registerLink($chapterId, -80);
            $this->logInvitation($submissionId, $chapterId, -90);
            $chapterSubmissionId = $this->deliver($chapterId, $titles[$index][0], $titles[$index][1], -60);
            $roundId = $this->openRound($chapterSubmissionId, WORKFLOW_STAGE_ID_EXTERNAL_REVIEW, 1, ReviewRound::REVIEW_ROUND_STATUS_ACCEPTED, $titles[$index]);
            $this->assignReviewer($chapterSubmissionId, $roundId, WORKFLOW_STAGE_ID_EXTERNAL_REVIEW, 1, 'reviewer', 'completed');
            $this->recordDecision($chapterSubmissionId, $roundId, WORKFLOW_STAGE_ID_EXTERNAL_REVIEW, Decision::ACCEPT, -20);
            $this->setStage($chapterSubmissionId, WORKFLOW_STAGE_ID_EDITING);
        }

        $copied = (new ChapterRollUp())->rollUp($this->proposals->getById($proposal->id), $this->users[self::VOLUME_EDITOR]);

        $this->addSummary('Volume', 'Watching the Watchers', Phase::COMPLETE, "All chapters accepted, {$copied} chapter files copied into the book", '—');
    }

    /**
     * Put one chapter of the collection volume into its lifecycle stage.
     */
    protected function applyStage(int $submissionId, int $chapterId, int $index, array $definition): void
    {
        $state = $this->states->getByChapterId($chapterId);
        $author = $definition['author'];
        $title = $definition['title'];
        $external = WORKFLOW_STAGE_ID_EXTERNAL_REVIEW;

        // Every chapter of an accepted proposal has been invited once.
        $this->logInvitation($submissionId, $chapterId, -38);

        switch ($definition['stage']) {
            case self::STAGE_INVITED:
                $this->states->setDeadline($state, $this->date(45, 'Y-m-d'));
                break;

            case self::STAGE_LINK_OPENED:
                $this->openLink($chapterId, -2);
                $this->states->setContribution($state, ChapterState::OPENED);
                $this->states->setDeadline($state, $this->date(45, 'Y-m-d'));
                break;

            case self::STAGE_REGISTERED:
                $this->registerLink($chapterId, -30);
                $this->states->setContribution($state, ChapterState::COMMITTED);
                $this->states->setDeadline($state, $this->date(60, 'Y-m-d'));
                break;

            case self::STAGE_DECLINED:
                $this->openLink($chapterId, -35);
                $this->states->setContribution($state, ChapterState::DECLINED);
                $this->backdate('ocm_chapter_state', 'chapter_id', $chapterId, ['declined_at' => -35]);
                $this->log(EmailLogRepository::EVENT_DECLINE, $this->editorEmail(), $submissionId, $chapterId, -35, null);
                break;

            case self::STAGE_WRITING:
                $this->registerLink($chapterId, -34);
                $this->states->setContribution($state, ChapterState::WRITING);
                $this->states->setDeadline($state, $this->date(6, 'Y-m-d'));
                $this->states->markReminderSent($state);
                $this->backdate('ocm_chapter_state', 'chapter_id', $chapterId, ['reminder_sent' => -1]);
                $this->log(EmailLogRepository::EVENT_REMINDER, $this->authorEmail($index), $submissionId, $chapterId, -1, null);
                break;

            case self::STAGE_OVERDUE:
                $this->registerLink($chapterId, -36);
                $this->states->setContribution($state, ChapterState::WRITING);
                $this->states->setDeadline($state, $this->date(-12, 'Y-m-d'));
                $this->states->markReminderSent($state);
                $this->states->registerOverdue($state);
                $this->states->registerOverdue($state);
                $this->backdate('ocm_chapter_state', 'chapter_id', $chapterId, ['reminder_sent' => -19, 'last_overdue' => -5]);
                $this->log(EmailLogRepository::EVENT_REMINDER, $this->authorEmail($index), $submissionId, $chapterId, -19, null);
                $this->log(EmailLogRepository::EVENT_REMINDER, $this->authorEmail($index), $submissionId, $chapterId, -12, null);
                $this->log(EmailLogRepository::EVENT_REMINDER, $this->authorEmail($index), $submissionId, $chapterId, -5, null);
                break;

            case self::STAGE_DELIVERED:
                $this->registerLink($chapterId, -33);
                $this->deliver($chapterId, $title, $author, -3);
                break;

            case self::STAGE_INTERNAL_REVIEW:
                $this->registerLink($chapterId, -33);
                $child = $this->deliver($chapterId, $title, $author, -15);
                $roundId = $this->openRound($child, WORKFLOW_STAGE_ID_INTERNAL_REVIEW, 1, ReviewRound::REVIEW_ROUND_STATUS_PENDING_REVIEWS, [$title, $author]);
                $this->assignReviewer($child, $roundId, WORKFLOW_STAGE_ID_INTERNAL_REVIEW, 1, 'reviewer', 'accepted');
                break;

            case self::STAGE_UNDER_REVIEW:
                $this->registerLink($chapterId, -33);
                $child = $this->deliver($chapterId, $title, $author, -20);
                $roundId = $this->openRound($child, $external, 1, ReviewRound::REVIEW_ROUND_STATUS_PENDING_REVIEWS, [$title, $author]);
                $this->assignReviewer($child, $roundId, $external, 1, 'reviewer', 'completed');
                $this->assignReviewer($child, $roundId, $external, 1, self::PREFIX . 'reviewer2', 'accepted');
                break;

            case self::STAGE_REVISIONS_REQUESTED:
                $this->registerLink($chapterId, -33);
                $child = $this->deliver($chapterId, $title, $author, -30);
                $roundId = $this->openRound($child, $external, 1, ReviewRound::REVIEW_ROUND_STATUS_REVISIONS_REQUESTED, [$title, $author]);
                $this->assignReviewer($child, $roundId, $external, 1, 'reviewer', 'completed');
                $this->assignReviewer($child, $roundId, $external, 1, self::PREFIX . 'reviewer2', 'completed');
                $this->recordDecision($child, $roundId, $external, Decision::PENDING_REVISIONS, -4);
                $this->states->setDeadline($state, $this->date(21, 'Y-m-d'));
                break;

            case self::STAGE_REVISION_SUBMITTED:
                $this->registerLink($chapterId, -33);
                $child = $this->deliver($chapterId, $title, $author, -32);
                $roundId = $this->openRound($child, $external, 1, ReviewRound::REVIEW_ROUND_STATUS_REVISIONS_SUBMITTED, [$title, $author]);
                $this->assignReviewer($child, $roundId, $external, 1, 'reviewer', 'completed');
                $this->assignReviewer($child, $roundId, $external, 1, self::PREFIX . 'reviewer2', 'completed');
                $this->recordDecision($child, $roundId, $external, Decision::PENDING_REVISIONS, -6);
                $this->addFile($child, $title . ' (revised)', SubmissionFile::SUBMISSION_FILE_REVIEW_REVISION, $author, -2, $roundId, $external, $this->authorUserId($chapterId));
                // Core recalculates the round status when reviewers are added.
                DB::table('review_rounds')->where('review_round_id', $roundId)->update(['status' => ReviewRound::REVIEW_ROUND_STATUS_REVISIONS_SUBMITTED]);
                break;

            case self::STAGE_ACCEPTED:
                $this->registerLink($chapterId, -37);
                $child = $this->deliver($chapterId, $title, $author, -30);
                $roundId = $this->openRound($child, $external, 1, ReviewRound::REVIEW_ROUND_STATUS_ACCEPTED, [$title, $author]);
                $this->assignReviewer($child, $roundId, $external, 1, 'reviewer', 'completed');
                $this->assignReviewer($child, $roundId, $external, 1, self::PREFIX . 'reviewer2', 'completed');
                $this->recordDecision($child, $roundId, $external, Decision::ACCEPT, -5);
                $this->setStage($child, WORKFLOW_STAGE_ID_EDITING);
                break;

            case self::STAGE_WITHDRAWN:
                $this->registerLink($chapterId, -36);
                $this->states->setContribution($state, ChapterState::WITHDRAWN);
                $this->backdate('ocm_chapter_state', 'chapter_id', $chapterId, ['cancelled_at' => -7]);
                $this->log(EmailLogRepository::EVENT_CANCEL, $this->editorEmail(), $submissionId, $chapterId, -7, null);
                break;
        }
    }

    /**
     * The chapter author uploads the first version: this spawns the hidden
     * chapter submission through the plugin's own spawner.
     *
     * @return int ID of the chapter submission
     */
    protected function deliver(int $chapterId, string $title, string $author, int $daysAgo): int
    {
        $chapterUser = $this->chapterUsers->getForChapter($chapterId)[0] ?? null;
        if (!$chapterUser) {
            throw new RuntimeException("Chapter {$chapterId} has no chapter author");
        }
        $tmp = tempnam(sys_get_temp_dir(), 'ocmfx');
        file_put_contents($tmp, $this->pdf($title, $author));
        try {
            $childId = (new ChapterSubmissionSpawner())->spawn($chapterUser, $tmp, $this->slug($title) . '.pdf');
        } finally {
            @unlink($tmp);
        }

        DB::table('submissions')->where('submission_id', $childId)->update([
            'date_submitted' => $this->date($daysAgo),
            'date_last_activity' => $this->date($daysAgo),
        ]);
        DB::table('submission_files')->where('submission_id', $childId)->update([
            'created_at' => $this->date($daysAgo),
            'updated_at' => $this->date($daysAgo),
        ]);
        DB::table(ChapterSubmissionRepository::TABLE)->where('chapter_id', $chapterId)->update(['date_spawned' => $this->date($daysAgo)]);

        return $childId;
    }

    /**
     * Open a review round on a chapter submission, move the submission into
     * that stage and put a copy of the manuscript up for review.
     *
     * @param array{0: string, 1: string} $file title, author of the review file
     */
    protected function openRound(int $chapterSubmissionId, int $stageId, int $round, int $status, array $file): int
    {
        $this->setStage($chapterSubmissionId, $stageId);
        $roundId = $this->createReviewRound($chapterSubmissionId, $stageId, $round, $status);
        $this->addFile(
            $chapterSubmissionId,
            $file[0],
            $stageId === WORKFLOW_STAGE_ID_INTERNAL_REVIEW ? SubmissionFile::SUBMISSION_FILE_INTERNAL_REVIEW_FILE : SubmissionFile::SUBMISSION_FILE_REVIEW_FILE,
            $file[1],
            -14,
            $roundId,
            $stageId
        );

        return $roundId;
    }

    /**
     * An editorial decision in a chapter submission's review round, recorded
     * directly: Repo::decision()->add() sends mail and needs a request.
     */
    protected function recordDecision(int $submissionId, int $reviewRoundId, int $stageId, int $decision, int $daysAgo): void
    {
        DB::table('edit_decisions')->insert([
            'submission_id' => $submissionId,
            'review_round_id' => $reviewRoundId,
            'stage_id' => $stageId,
            'round' => (int) DB::table('review_rounds')->where('review_round_id', $reviewRoundId)->value('round'),
            'editor_id' => $this->users[self::VOLUME_EDITOR],
            'decision' => $decision,
            'date_decided' => $this->date($daysAgo),
        ]);
    }

    protected function setStage(int $submissionId, int $stageId): void
    {
        DB::table('submissions')->where('submission_id', $submissionId)->update(['stage_id' => $stageId]);
    }

    protected function authorUserId(int $chapterId): ?int
    {
        return $this->chapterUsers->getForChapter($chapterId)[0]?->userId ?? null;
    }

    // ------------------------------------------------------------------
    // Building blocks
    // ------------------------------------------------------------------

    protected function createBook(string $title, string $abstract, int $stageId): int
    {
        $locale = $this->context->getPrimaryLocale();
        $submission = Repo::submission()->newDataObject([
            'contextId' => $this->context->getId(),
            'locale' => $locale,
            'stageId' => $stageId,
            'workType' => Submission::WORK_TYPE_EDITED_VOLUME,
            'submissionProgress' => '',
            'status' => Submission::STATUS_QUEUED,
            'dateSubmitted' => $this->date(-50),
        ]);
        $publication = Repo::publication()->newDataObject([
            'title' => [$locale => $title],
            'abstract' => [$locale => '<p>' . htmlspecialchars($abstract) . '</p>'],
            'locale' => $locale,
            'version' => 1,
        ]);
        $submissionId = Repo::submission()->add($submission, $publication, $this->context);

        // The volume editor submitted the proposal and is the book's editor
        // contributor; the series editor handles the proposal and the book.
        $this->assignStage($submissionId, self::VOLUME_EDITOR, Role::ROLE_ID_AUTHOR);
        $this->assignStage($submissionId, 'editor', Role::ROLE_ID_SUB_EDITOR);
        $this->addVolumeEditorContributor($submissionId);

        // Recorded right away so that --reset also cleans up after a failed run.
        $this->submissionIds[] = $submissionId;
        $this->storeSubmissionIds($this->submissionIds);

        return $submissionId;
    }

    /**
     * List the volume editor as a contributor with the Editor role, which is
     * how VolumeEditors recognises them.
     */
    protected function addVolumeEditorContributor(int $submissionId): void
    {
        $submission = Repo::submission()->get($submissionId);
        $author = Repo::author()->newAuthorFromUser(Repo::user()->get($this->users[self::VOLUME_EDITOR]), $submission, $this->context);
        $author->setData('publicationId', $submission->getData('currentPublicationId'));
        $author->setData('seq', 0);
        $author->setContributorRoles(
            ContributorRole::query()
                ->withContextId($this->context->getId())
                ->withIdentifier(ContributorRoleIdentifier::EDITOR->getName())
                ->limit(1)
                ->get()
                ->all()
        );
        Repo::author()->add($author);
    }

    /**
     * @param array<int, array{0: string, 1: string, 2?: string}> $chapters title, author name, e-mail
     */
    protected function createProposal(int $submissionId, string $concept, array $chapters, int $deadlineInDays)
    {
        $locale = $this->context->getPrimaryLocale();
        $proposal = $this->proposals->create(
            $submissionId,
            [$locale => $concept],
            [$locale => implode("\n", array_map(fn ($c) => '- ' . $c[0], $chapters))],
            $this->date($deadlineInDays, 'Y-m-d')
        );
        $rows = [];
        foreach ($chapters as $index => $chapter) {
            $rows[] = [
                'title' => [$locale => $chapter[0]],
                'abstract' => [$locale => 'Abstract of “' . $chapter[0] . '”.'],
                'authorName' => $chapter[1],
                'authorEmail' => $chapter[2] ?? $this->slug($chapter[1]) . '@example.org',
            ];
        }
        $this->proposals->replaceChapters($proposal->id, $rows);

        return $proposal;
    }

    protected function openLink(int $chapterId, int $daysAgo): void
    {
        foreach ($this->chapterUsers->getForChapter($chapterId) as $chapterUser) {
            $this->chapterUsers->markOpened($chapterUser);
            $this->backdate('ocm_chapter_users', 'chapter_user_id', $chapterUser->id, ['date_first_opened' => $daysAgo]);
        }
    }

    /**
     * The materializer already linked the existing account; record that the
     * author opened the link and registered on the given day.
     */
    protected function registerLink(int $chapterId, int $daysAgo): void
    {
        foreach ($this->chapterUsers->getForChapter($chapterId) as $chapterUser) {
            $this->chapterUsers->markOpened($chapterUser);
            $this->backdate('ocm_chapter_users', 'chapter_user_id', $chapterUser->id, [
                'date_first_opened' => $daysAgo,
                'date_registered' => $daysAgo,
            ]);
        }
    }

    protected function addFile(
        int $submissionId,
        string $title,
        int $fileStage,
        string $author,
        int $daysAgo = -5,
        ?int $reviewRoundId = null,
        int $stageId = WORKFLOW_STAGE_ID_EXTERNAL_REVIEW,
        ?int $uploaderUserId = null,
        ?int $chapterId = null
    ): int {
        $locale = $this->context->getPrimaryLocale();
        $name = $this->slug($title) . '.pdf';
        $dir = Repo::submissionFile()->getSubmissionDir($this->context->getId(), $submissionId);
        $fileId = app()->get('file')->addFromString(
            $this->pdf($title, $author),
            $dir . '/' . uniqid() . '.pdf',
            'application/pdf'
        );

        $isChapter = $chapterId || (new ChapterSubmissionRepository())->isChapterSubmission($submissionId);
        $genre = DB::table('genres')
            ->where('context_id', $this->context->getId())
            ->where('entry_key', $isChapter ? 'CHAPTER' : 'MANUSCRIPT')
            ->first();

        $params = [
            'submissionId' => $submissionId,
            'fileId' => $fileId,
            // Review-stage files are moved into place below: add() validates
            // them against a review round and refreshes author notifications,
            // which needs an HTTP request with a context.
            'fileStage' => $reviewRoundId ? SubmissionFile::SUBMISSION_FILE_SUBMISSION : $fileStage,
            'genreId' => $genre?->genre_id,
            'name' => [$locale => $name],
            'uploaderUserId' => $uploaderUserId ?? $this->users['author'],
            'viewable' => false,
        ];
        if ($chapterId) {
            $params['chapterId'] = $chapterId;
        }
        $submissionFileId = Repo::submissionFile()->add(Repo::submissionFile()->newDataObject($params));
        $update = [
            'created_at' => $this->date($daysAgo),
            'updated_at' => $this->date($daysAgo),
        ];
        if ($reviewRoundId) {
            $update['file_stage'] = $fileStage;
            $update['assoc_type'] = PKPApplication::ASSOC_TYPE_REVIEW_ROUND;
            $update['assoc_id'] = $reviewRoundId;
            DB::table('review_round_files')->insert([
                'submission_id' => $submissionId,
                'review_round_id' => $reviewRoundId,
                'stage_id' => $stageId,
                'submission_file_id' => $submissionFileId,
            ]);
        }
        DB::table('submission_files')->where('submission_file_id', $submissionFileId)->update($update);

        return $submissionFileId;
    }

    protected function createReviewRound(int $submissionId, int $stageId, int $round, int $status): int
    {
        /** @var \PKP\submission\reviewRound\ReviewRoundDAO $dao */
        $dao = DAORegistry::getDAO('ReviewRoundDAO');
        $submission = Repo::submission()->get($submissionId);
        $reviewRound = $dao->build($submissionId, $submission->getData('currentPublicationId'), $stageId, $round, $status);

        return (int) $reviewRound->getId();
    }

    /**
     * @param string $progress awaiting | accepted | completed
     */
    protected function assignReviewer(int $submissionId, int $reviewRoundId, int $stageId, int $round, string $username, string $progress): int
    {
        $reviewerId = $this->users[$username];
        $data = [
            'submissionId' => $submissionId,
            'reviewerId' => $reviewerId,
            'reviewRoundId' => $reviewRoundId,
            'stageId' => $stageId,
            'round' => $round,
            'reviewMethod' => ReviewAssignment::SUBMISSION_REVIEW_METHOD_DOUBLEANONYMOUS,
            'dateAssigned' => $this->date(-14),
            'dateNotified' => $this->date(-14),
            'dateResponseDue' => $this->date(-7),
            'dateDue' => $this->date(14),
            'declined' => false,
            'cancelled' => false,
            'requestResent' => false,
            'competingInterestsDeclared' => false,
            'isReviewPubliclyVisible' => false,
            'reminderWasAutomatic' => 0,
            'step' => 1,
            'considered' => ReviewAssignment::REVIEW_ASSIGNMENT_NEW,
        ];
        if ($progress !== 'awaiting') {
            $data['dateConfirmed'] = $this->date(-12);
            $data['step'] = 3;
        }
        if ($progress === 'completed') {
            $data['dateCompleted'] = $this->date(-6);
            $data['step'] = 4;
        }

        $reviewId = Repo::reviewAssignment()->add(Repo::reviewAssignment()->newDataObject($data));

        // Reviewers see the files put up for review in their round.
        $reviewFileIds = DB::table('review_round_files')->where('review_round_id', $reviewRoundId)->pluck('submission_file_id');
        foreach ($reviewFileIds as $submissionFileId) {
            DB::table('review_files')->insert(['review_id' => $reviewId, 'submission_file_id' => $submissionFileId]);
        }

        if ($progress === 'completed') {
            DB::table('submission_comments')->insert([
                'comment_type' => SubmissionComment::COMMENT_TYPE_PEER_REVIEW,
                'role_id' => Role::ROLE_ID_REVIEWER,
                'submission_id' => $submissionId,
                'assoc_id' => $reviewId,
                'author_id' => $reviewerId,
                'comment_title' => '',
                'comments' => '<p>Fixture review: the argument is clear; section 3 needs more comparative material.</p>',
                'date_posted' => $this->date(-6),
                'date_modified' => $this->date(-6),
                'viewable' => 1,
            ]);
        }

        return $reviewId;
    }

    protected function logInvitation(int $submissionId, int $chapterId, int $daysAgo): void
    {
        foreach ($this->chapterUsers->getForChapter($chapterId) as $chapterUser) {
            $author = Repo::author()->get($chapterUser->authorId);
            $this->log(EmailLogRepository::EVENT_INVITATION, (string) $author?->getEmail(), $submissionId, $chapterId, $daysAgo, $this->users[self::VOLUME_EDITOR], ChapterInvitation::class);
            $this->backdate('ocm_chapter_users', 'chapter_user_id', $chapterUser->id, ['date_invited' => $daysAgo]);
        }
    }

    protected function log(string $event, string $recipient, int $submissionId, int $chapterId, int $daysAgo, ?int $sentBy, ?string $mailable = null): void
    {
        $id = $this->emailLog->log($event, $recipient, false, $mailable, $sentBy, $submissionId, $chapterId);
        DB::table('ocm_email_log')->where('log_id', $id)->update(['date_sent' => $this->date($daysAgo)]);
    }

    /**
     * Sign-in details and the chapter's one-click link: authors with an
     * account sign in first, then open the link to reach their chapter page.
     */
    protected function loginHint(int $chapterId, int $index, array $definition): string
    {
        $chapterUser = $this->chapterUsers->getForChapter($chapterId)[0] ?? null;
        $login = $definition['account'] ? $this->authorUsername($index) . ' / ' . self::PASSWORD . '  ' : '';
        if (!$chapterUser) {
            return $login ?: '—';
        }
        $request = Application::get()->getRequest();
        return $login . $request->getDispatcher()->url(
            $request,
            PKPApplication::ROUTE_PAGE,
            $this->context->getPath(),
            'ompCollectionManager',
            'chapter',
            [$chapterUser->linkKey]
        );
    }

    protected function addSummary(string $item, string $title, string $status, string $stage, string $access): void
    {
        $this->summary[] = compact('item', 'title', 'status', 'stage', 'access');
    }

    // ------------------------------------------------------------------
    // Users
    // ------------------------------------------------------------------

    protected function ensureStaffUsers(): void
    {
        foreach (['admin', 'author', 'editor', 'reviewer'] as $username) {
            $user = Repo::user()->getByUsername($username, true);
            if (!$user) {
                throw new RuntimeException("User '{$username}' is missing; run `php tools/devSetup.php users` first.");
            }
            $this->users[$username] = (int) $user->getId();
        }
        $this->ensureUser(self::PREFIX . 'reviewer2', 'Robin Second-Reviewer', Role::ROLE_ID_REVIEWER);
        $this->ensureUser(self::VOLUME_EDITOR, 'Valeria Volume-Editor', Role::ROLE_ID_AUTHOR);
    }

    protected function ensureUser(string $username, string $fullName, int $roleId): int
    {
        $user = Repo::user()->getByUsername($username, true);
        [$given, $family] = array_pad(preg_split('/\s+/', $fullName, 2), 2, '');
        if ($user && $user->getFullName() !== $fullName) {
            // Chapter lists change between fixture versions; keep names in step.
            Repo::user()->edit($user, ['givenName' => ['en' => $given], 'familyName' => ['en' => $family]]);
        }
        if (!$user) {
            $user = Repo::user()->newDataObject();
            $user->setUsername($username);
            $user->setEmail($username . '@example.org');
            $user->setPassword(Validation::encryptCredentials($username, self::PASSWORD));
            $user->setGivenName($given, 'en');
            $user->setFamilyName($family, 'en');
            $user->setCountry('DE');
            $user->setDateRegistered(Core::getCurrentDate());
            $user->setDateValidated(Core::getCurrentDate());
            $user->setMustChangePassword(false);
            Repo::user()->add($user);
            $user = Repo::user()->getByUsername($username, true);
        }
        $userId = (int) $user->getId();

        $groupId = $this->defaultGroupId($roleId);
        if (!UserUserGroup::withUserId($userId)->withUserGroupIds([$groupId])->first()) {
            UserUserGroup::create([
                'userId' => $userId,
                'userGroupId' => $groupId,
                'dateStart' => null,
                'dateEnd' => null,
                'masthead' => null,
            ]);
        }

        return $this->users[$username] = $userId;
    }

    protected function assignStage(int $submissionId, string $username, int $roleId): void
    {
        Repo::stageAssignment()->build($submissionId, $this->defaultGroupId($roleId), $this->users[$username]);
    }

    protected function defaultGroupId(int $roleId): int
    {
        $group = UserGroup::withContextIds([$this->context->getId()])
            ->withRoleIds([$roleId])
            ->orderById()
            ->first();
        if (!$group) {
            throw new RuntimeException("No user group for role {$roleId}.");
        }

        return (int) $group->userGroupId;
    }

    protected function authorUsername(int $index): string
    {
        return sprintf('%sch%02d', self::PREFIX, $index + 1);
    }

    protected function authorEmail(int $index): string
    {
        return $this->authorUsername($index) . '@example.org';
    }

    protected function editorEmail(): string
    {
        return (string) Repo::user()->get($this->users[self::VOLUME_EDITOR])->getEmail();
    }

    // ------------------------------------------------------------------
    // Reset
    // ------------------------------------------------------------------

    protected function deleteSubmission(int $submissionId): void
    {
        $submission = Repo::submission()->get($submissionId);
        $proposal = $this->proposals->getBySubmissionId($submissionId);

        $chapterIds = $proposal
            ? array_values(array_filter(array_map(fn ($c) => $c->chapterId, $this->proposals->getChapters($proposal->id))))
            : [];

        // Chapter submissions first: they hang off the book's chapters.
        $chapterSubmissions = new ChapterSubmissionRepository();
        foreach ($chapterSubmissions->getForBook($submissionId) as $link) {
            $this->deleteCoreSubmission((int) $link->submission_id);
        }
        $chapterSubmissions->deleteForBook($submissionId);

        DB::transaction(function () use ($submissionId, $proposal, $chapterIds) {
            if ($chapterIds) {
                DB::table('ocm_chapter_state')->whereIn('chapter_id', $chapterIds)->delete();
                DB::table('ocm_chapter_users')->whereIn('chapter_id', $chapterIds)->delete();
            }
            DB::table('ocm_email_log')->where('submission_id', $submissionId)->delete();
            if ($proposal) {
                $this->proposals->delete($proposal->id);
            }
        });

        if ($submission) {
            $this->deleteCoreSubmission($submissionId);
        }
    }

    protected function deleteCoreSubmission(int $submissionId): void
    {
        $submission = Repo::submission()->get($submissionId);
        if (!$submission) {
            return;
        }
        // Deleting review-stage files refreshes author notifications, which
        // needs an HTTP request; demote them first, as addFile() does.
        DB::table('review_round_files')->where('submission_id', $submissionId)->delete();
        DB::table('submission_files')
            ->where('submission_id', $submissionId)
            ->where('file_stage', '<>', SubmissionFile::SUBMISSION_FILE_SUBMISSION)
            ->update([
                'file_stage' => SubmissionFile::SUBMISSION_FILE_SUBMISSION,
                'assoc_type' => null,
                'assoc_id' => null,
            ]);
        Repo::submission()->delete($submission);
    }

    /** @return int[] */
    protected function getStoredSubmissionIds(): array
    {
        $value = DAORegistry::getDAO('PluginSettingsDAO')->getSetting(
            $this->context->getId(),
            OcmSchemaMigration::PLUGIN_NAME,
            self::SETTING_SUBMISSIONS
        );

        return is_array($value) ? array_map('intval', $value) : [];
    }

    protected function storeSubmissionIds(array $ids): void
    {
        DAORegistry::getDAO('PluginSettingsDAO')->updateSetting(
            $this->context->getId(),
            OcmSchemaMigration::PLUGIN_NAME,
            self::SETTING_SUBMISSIONS,
            array_values($ids),
            'object'
        );
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    protected function date(int $days, string $format = 'Y-m-d H:i:s'): string
    {
        return date($format, strtotime(($days >= 0 ? '+' : '') . $days . ' days'));
    }

    /**
     * @param array<string,int> $columns column => days relative to now
     */
    protected function backdate(string $table, string $key, int $id, array $columns): void
    {
        DB::table($table)->where($key, $id)->update(array_map(fn ($days) => $this->date($days), $columns));
    }

    protected function slug(string $text): string
    {
        $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text) ?: $text;
        return trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($ascii)), '-');
    }

    /**
     * A minimal one-page PDF so downloaded fixture files open in a viewer.
     */
    protected function pdf(string $title, string $author): string
    {
        $escape = fn (string $s) => str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $s) ?: $s);
        $stream = "BT /F1 18 Tf 72 720 Td ({$escape($title)}) Tj ET\n"
            . "BT /F1 12 Tf 72 690 Td ({$escape($author)}) Tj ET\n"
            . "BT /F1 10 Tf 72 660 Td (Fixture file generated by the OMP Collection Manager dev setup.) Tj ET";
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length ' . strlen($stream) . " >>\nstream\n{$stream}\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
        ];
        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $i => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1) . " 0 obj\n{$object}\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }
        $pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";

        return $pdf;
    }
}
