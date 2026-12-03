<?php

/**
 * @file pages/VolumePageHandler.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class VolumePageHandler
 * @ingroup plugins_generic_ompCollectionManager
 * @brief The volume page for chapter authors, reached through their chapter
 *        link (before or after they created an account), and the volume's
 *        downloads, calendar and uploaded citation styles.
 */

namespace APP\plugins\generic\ompCollectionManager\pages;

use APP\facades\Repo;
use APP\handler\Handler;
use APP\plugins\generic\ompCollectionManager\classes\volume\CitationStyleRepository;
use APP\plugins\generic\ompCollectionManager\classes\volume\IcsCalendar;
use APP\plugins\generic\ompCollectionManager\classes\volume\MilestoneRepository;
use APP\plugins\generic\ompCollectionManager\classes\volume\VolumeAccess;
use APP\plugins\generic\ompCollectionManager\classes\volume\VolumeFileRepository;
use APP\plugins\generic\ompCollectionManager\classes\volume\Timeline;
use APP\plugins\generic\ompCollectionManager\classes\volume\VolumePage;
use APP\plugins\generic\ompCollectionManager\OmpCollectionManagerPlugin;
use APP\template\TemplateManager;
use PKP\security\authorization\ContextRequiredPolicy;

class VolumePageHandler extends Handler
{
    public const OP_ABOUT = 'about';
    public const OP_FILE = 'volumeFile';
    public const OP_CALENDAR = 'volumeCalendar';
    public const OP_CITATION_STYLE = 'citationStyle';
    public const OPS = [self::OP_ABOUT, self::OP_FILE, self::OP_CALENDAR, self::OP_CITATION_STYLE];

    /**
     * Reachable without a login on presses that restrict site access. Each
     * op checks the chapter link itself; volumeFile by book ID still needs
     * a logged-in volume editor or manager. A citation style uploaded to
     * the press is no secret: anyone may download it.
     */
    public const LOGIN_EXEMPT_OPS = self::OPS;

    /** volumeFile/{FILE_BY_KEY}/{linkKey}/{id} or volumeFile/{FILE_BY_BOOK}/{bookId}/{id} */
    public const FILE_BY_KEY = 'key';
    public const FILE_BY_BOOK = 'book';

    public function __construct(protected OmpCollectionManagerPlugin $plugin)
    {
        parent::__construct();
    }

    public function authorize($request, &$args, $roleAssignments)
    {
        $this->addPolicy(new ContextRequiredPolicy($request));

        return parent::authorize($request, $args, $roleAssignments);
    }

    public function about($args, $request)
    {
        $key = (string) ($args[0] ?? '');
        [$proposal, $row, $chapterUser, $error] = VolumeAccess::byLinkKey($request, $key);
        if ($error) {
            return $this->refuse($request, $error);
        }

        $chapterSubmission = $row->chapterSubmissionId && $request->getUser()
            ? Repo::submission()->get($row->chapterSubmissionId)
            : null;
        $vars = (new VolumePage($proposal))->build(
            $row,
            fn (int $id) => $request->url(null, OmpCollectionManagerPlugin::PAGE, self::OP_FILE, [self::FILE_BY_KEY, $key, $id]),
            $request->url(null, OmpCollectionManagerPlugin::PAGE, ChapterHandler::OP_CHAPTER, [$key]),
            $request->url(null, OmpCollectionManagerPlugin::PAGE, self::OP_CALENDAR, [$key]),
            $chapterSubmission ? Repo::submission()->getWorkflowUrlByUserRoles($chapterSubmission, (int) $request->getUser()->getId()) : null
        );

        return $this->display($request, 'volumeAbout.tpl', $vars);
    }

    public function volumeFile($args, $request)
    {
        [$mode, $ref, $id] = [(string) ($args[0] ?? ''), (string) ($args[1] ?? ''), (int) ($args[2] ?? 0)];
        $proposal = match ($mode) {
            self::FILE_BY_KEY => VolumeAccess::byLinkKey($request, $ref)[0],
            self::FILE_BY_BOOK => VolumeAccess::manageable($request, (int) $ref),
            default => null,
        };
        $files = new VolumeFileRepository();
        $file = $proposal && $id ? $files->get($id) : null;
        // A link of one volume never opens a file of another.
        if (!$file || (int) $file->submission_id !== $proposal->submissionId) {
            return $this->refuse($request, 'volumePage.fileNotFound');
        }

        app()->get('file')->download((int) $file->file_id, (string) $file->original_name);
        exit;
    }

    /** citationStyle/{id}: a CSL style uploaded to this press. */
    public function citationStyle($args, $request)
    {
        $style = (new CitationStyleRepository())->get((int) $request->getContext()->getId(), (int) ($args[0] ?? 0));
        if (!$style) {
            return $this->refuse($request, 'volumePage.fileNotFound');
        }
        $name = pathinfo((string) $style->file_name, PATHINFO_FILENAME);
        $name = preg_replace('/[^A-Za-z0-9._-]+/', '-', $name) ?: 'style';

        header('Content-Type: application/vnd.citationstyles.style+xml; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $name . '.csl"');
        header('X-Content-Type-Options: nosniff');
        echo $style->csl;
        exit;
    }

    public function volumeCalendar($args, $request)
    {
        [$proposal, $row, , $error] = VolumeAccess::byLinkKey($request, (string) ($args[0] ?? ''));
        if ($error) {
            return $this->refuse($request, $error);
        }
        $page = new VolumePage($proposal);
        $milestones = Timeline::personal(
            (new MilestoneRepository())->forBook($proposal->submissionId),
            $row?->state?->deadline,
            __('plugins.generic.ompCollectionManager.volumePage.ownDeadline')
        );
        $title = (string) $page->book()?->getCurrentPublication()?->getLocalizedTitle();
        $ics = IcsCalendar::render(
            $title,
            $milestones,
            (string) (parse_url($request->getBaseUrl(), PHP_URL_HOST) ?: 'localhost'),
            gmdate('Ymd\THis\Z')
        );

        header('Content-Type: text/calendar; charset=utf-8');
        header('Content-Disposition: attachment; filename="volume.ics"');
        echo $ics;
        exit;
    }

    protected function refuse($request, string $error)
    {
        if ($error === VolumeAccess::LOGIN_REQUIRED) {
            return $this->display($request, 'chapterMessage.tpl', [
                'message' => __('plugins.generic.ompCollectionManager.volumePage.loginRequired'),
                'loginUrl' => $request->url(null, 'login', null, null, ['source' => $request->getRequestUrl()]),
            ]);
        }

        return $this->display($request, 'chapterMessage.tpl', [
            'message' => __('plugins.generic.ompCollectionManager.' . $error),
        ]);
    }

    protected function display($request, string $template, array $vars)
    {
        $templateMgr = TemplateManager::getManager($request);
        $templateMgr->addStyleSheet(
            'ompCollectionManagerVolume',
            $request->getBaseUrl() . '/' . $this->plugin->getPluginPath() . '/css/volume.css',
            ['contexts' => 'frontend']
        );
        $templateMgr->assign(array_merge([
            'ocmStyles' => $this->plugin->getTemplateResource('ocmStyles.tpl'),
            'volumeContent' => $this->plugin->getTemplateResource('volumeContent.tpl'),
        ], $vars));

        return $templateMgr->display($this->plugin->getTemplateResource($template));
    }
}
