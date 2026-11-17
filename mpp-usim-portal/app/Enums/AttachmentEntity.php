<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;

/** Values must match the ENUM column in schema.mysql.sql. */
enum AttachmentEntity: string
{
    use EnumHelpers;

    case Proposal = 'proposal';
    case EAduan = 'e_aduan';
    case LetterheadRequest = 'letterhead_request';
    case VolunteerProgram = 'volunteer_program';
    case Announcement = 'announcement';
    case ProposalReview = 'proposal_review';
}
