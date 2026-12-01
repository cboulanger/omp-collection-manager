<?php

/**
 * @file classes/Proposal.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class Proposal
 * @ingroup plugins_generic_ompCollectionManager
 * @brief Proposal attached to a submission in the pre-submission pipeline.
 */

namespace APP\plugins\generic\ompCollectionManager\classes;

class Proposal
{
    public int $id;
    public int $submissionId;
    /** @var array<string,string> */
    public array $concept = [];
    /** @var array<string,string>|null */
    public ?array $outline = null;
    public string $phase = Phase::PROPOSAL;
    public ?string $deadlineDefault = null;
    public ?string $dateSubmitted = null;
    public ?string $dateDecided = null;
    public ?int $decidedBy = null;
    public ?string $decisionNote = null;
    public string $dateCreated;
    public string $dateModified;

    public static function fromRow(object $row): self
    {
        $proposal = new self();
        $proposal->id = (int) $row->proposal_id;
        $proposal->submissionId = (int) $row->submission_id;
        $proposal->concept = self::decodeLocalized($row->concept);
        $proposal->outline = $row->outline === null ? null : self::decodeLocalized($row->outline);
        $proposal->phase = (string) $row->phase;
        $proposal->deadlineDefault = $row->deadline_default;
        $proposal->dateSubmitted = $row->date_submitted;
        $proposal->dateDecided = $row->date_decided;
        $proposal->decidedBy = $row->decided_by === null ? null : (int) $row->decided_by;
        $proposal->decisionNote = $row->decision_note;
        $proposal->dateCreated = (string) $row->date_created;
        $proposal->dateModified = (string) $row->date_modified;
        return $proposal;
    }

    public static function encodeLocalized(array $values): string
    {
        return json_encode($values, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    private static function decodeLocalized(?string $json): array
    {
        if ($json === null || $json === '') {
            return [];
        }
        $decoded = json_decode($json, true);
        return is_array($decoded) ? $decoded : [];
    }
}
