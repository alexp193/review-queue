<?php

namespace Tests\Unit;

use App\Enums\SuggestedAction;
use App\Services\ModerationHeuristicService;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for ModerationHeuristicService.
 *
 * Verifies the rule engine detects risky content correctly and
 * produces the expected score, flags, and suggested action.
 * No database needed — pure service logic.
 */
class ModerationHeuristicTest extends TestCase
{
    private ModerationHeuristicService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new ModerationHeuristicService();
    }

    public function test_suspicious_content_increases_score_adds_flags_and_suggests_rejection(): void
    {
        $result = $this->service->analyze(
            'URGENT SCAM ALERT',
            'This is spam and fraud. Visit https://bad.example.com and https://worse.example.com now. Phishing attempt.'
        );

        // Score should be high enough to trigger the reject threshold (≥70)
        $this->assertGreaterThanOrEqual(70, $result['risk_score']);
        $this->assertLessThanOrEqual(100, $result['risk_score']);
        $this->assertNotEmpty($result['flags']);
        $this->assertEquals(SuggestedAction::REJECT, $result['suggested_action']);
    }
}
