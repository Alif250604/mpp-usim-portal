<?php

namespace Tests\Unit;

use App\Enums\AccountStatus;
use App\Enums\AduanStatus;
use App\Enums\AnnouncementStatus;
use App\Enums\LetterheadStatus;
use App\Enums\ProposalStatus;
use App\Support\StatusTone;
use PHPUnit\Framework\TestCase;

/** 22 Nov 2026: every stored status has a colour chosen on purpose, so a new status cannot silently fall back to "closed". */
class StatusToneTest extends TestCase
{
    public function test_every_status_has_its_own_tone(): void
    {
        $kinds = ['account' => AccountStatus::class, 'proposal' => ProposalStatus::class, 'aduan' => AduanStatus::class,
            'letterhead' => LetterheadStatus::class, 'announcement' => AnnouncementStatus::class];

        foreach ($kinds as $kind => $enum) {
            foreach ($enum::cases() as $case) {
                $this->assertArrayHasKey($case->value, StatusTone::TONES[$kind], "$kind status '{$case->value}' has no tone");
            }
        }
    }

    public function test_the_same_word_gets_the_same_colour_everywhere(): void
    {
        $this->assertSame('status-waiting', StatusTone::css('account', 'pending'));
        $this->assertSame('status-waiting', StatusTone::css('proposal', ProposalStatus::Pending));
        $this->assertSame('status-waiting', StatusTone::css('letterhead', LetterheadStatus::Pending));
        $this->assertSame('status-refused', StatusTone::css('proposal', 'rejected'));
        $this->assertSame('status-refused', StatusTone::css('letterhead', 'rejected'));
        $this->assertSame('status-closed', StatusTone::css('program', 'full'));
        $this->assertSame('status-closed', StatusTone::css('proposal', 'made_up'));
    }
}
