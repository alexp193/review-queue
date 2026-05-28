<?php

namespace Database\Seeders;

use App\Models\Item;
use App\Services\ModerationHeuristicService;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

/**
 * Seeds the items table with realistic sample data covering:
 *   - All three statuses: pending, approved, rejected
 *   - All risk levels: low, medium, high
 *   - Items that trigger each heuristic flag
 *
 * The heuristic is run via the service so seed data is consistent
 * with what the live app produces.
 */
class ItemSeeder extends Seeder
{
    use WithoutModelEvents;

    public function __construct(
        private readonly ModerationHeuristicService $heuristic,
    ) {}

    public function run(): void
    {
        $this->createPendingItems();
        $this->createApprovedItems();
        $this->createRejectedItems();
    }

    // -------------------------------------------------------------------------
    // Pending items — varied risk levels and flags for demo purposes
    // -------------------------------------------------------------------------

    private function createPendingItems(): void
    {
        $items = [
            // Low risk — normal legitimate submission
            [
                'title'   => 'Onboarding questions for new team members',
                'content' => 'Hi, I recently joined the team and have a few questions about the onboarding process. Could someone walk me through the standard setup steps? I would appreciate any guidance on tooling and access requests.',
            ],

            // Low risk — straightforward support ticket
            [
                'title'   => 'Request for shared calendar access',
                'content' => 'I would like to request access to the shared team calendar. My current access level does not include it. Please let me know what steps I need to take to get this sorted out.',
            ],

            // Medium risk — all-caps title triggers aggressive_formatting flag
            [
                'title'   => 'HELP NEEDED IMMEDIATELY WITH SYSTEM ACCESS',
                'content' => 'I have been locked out of my account since yesterday morning. I have tried the usual steps but nothing is working. Please assist as soon as possible.',
            ],

            // Medium risk — two links trigger multiple_links flag
            [
                'title'   => 'Feedback on the new dashboard',
                'content' => 'I have reviewed the new dashboard at https://example.com/dashboard and compared it to the old one at https://example.com/old-dashboard. Overall the experience is improved but there are a few usability issues I would like to discuss.',
            ],

            // Medium/High risk — suspicious keyword "urgent" triggers flag
            [
                'title'   => 'Urgent: Account verification required',
                'content' => 'This is an urgent notice. Your account requires verification before the end of the business day. Please complete the verification steps using the provided link.',
            ],

            // High risk — multiple suspicious keywords (spam + fake)
            [
                'title'   => 'Earn money fast — not fake not spam',
                'content' => 'This is completely legitimate. I am not spam and this is not fake. Just follow the steps and you will earn money quickly. No scam involved. Act now.',
            ],

            // Low risk — but very short content triggers low_information flag
            [
                'title'   => 'Quick question',
                'content' => 'Is this on?',
            ],

            // High risk — phishing keyword + all-caps title + multiple links
            [
                'title'   => 'IMPORTANT PHISHING ALERT',
                'content' => 'Warning: phishing attempt detected. Verify your identity at https://legit-site.example.com/verify and report any issues to https://security.example.com/report. Urgent action required.',
            ],
        ];

        foreach ($items as $data) {
            $assessment = $this->heuristic->analyze($data['title'], $data['content']);
            Item::create([
                'title'            => $data['title'],
                'content'          => $data['content'],
                'status'           => 'pending',
                'risk_score'       => $assessment['risk_score'],
                'suggested_action' => $assessment['suggested_action'],
                'flags'            => $assessment['flags'],
            ]);
        }
    }

    // -------------------------------------------------------------------------
    // Already-reviewed items — approved
    // -------------------------------------------------------------------------

    private function createApprovedItems(): void
    {
        $items = [
            [
                'title'         => 'Monthly team retrospective notes',
                'content'       => 'Here are the summarized notes from our monthly retrospective session. We covered sprint velocity, blockers, and team morale. Action items have been documented in the project tracker.',
                'reviewer_note' => 'Legitimate team documentation. Approved.',
            ],
            [
                'title'         => 'New feature proposal for export functionality',
                'content'       => 'I am proposing we add a CSV export option to the reports section. This would allow users to download data for offline analysis. I have outlined the scope and estimated effort in the attached document.',
                'reviewer_note' => 'Solid proposal. Approved for review in next sprint planning.',
            ],
            [
                'title'         => 'Bug report: pagination resets on filter change',
                'content'       => 'When applying a filter in the queue view, the current page resets to page 1 unexpectedly. Steps to reproduce: navigate to page 3, then apply any filter. Expected: stay on current page or show reasonable result. Actual: jumps back to page 1.',
                'reviewer_note' => null,
            ],
        ];

        foreach ($items as $data) {
            $assessment = $this->heuristic->analyze($data['title'], $data['content']);
            Item::create([
                'title'            => $data['title'],
                'content'          => $data['content'],
                'status'           => 'approved',
                'risk_score'       => $assessment['risk_score'],
                'suggested_action' => $assessment['suggested_action'],
                'flags'            => $assessment['flags'],
                'reviewer_note'    => $data['reviewer_note'],
                'reviewed_at'      => now()->subHours(rand(1, 48)),
            ]);
        }
    }

    // -------------------------------------------------------------------------
    // Already-reviewed items — rejected
    // -------------------------------------------------------------------------

    private function createRejectedItems(): void
    {
        $items = [
            [
                'title'         => 'You have been selected! Claim your prize now — urgent!',
                'content'       => 'Congratulations! You are our lucky winner. This is not spam. Claim your prize at https://prize-claim.example.com and verify your identity at https://verify.example.com. Act now before this offer expires. Not a scam.',
                'reviewer_note' => 'Clear spam with multiple suspicious keywords and external links. Rejected.',
            ],
            [
                'title'         => 'FRAUD DETECTED — IMMEDIATE ACTION NEEDED',
                'content'       => 'This is an urgent fraud alert. Your account has been compromised. Verify immediately at https://secure-verify.example.com to prevent unauthorized access. Also visit https://fraud-alert.example.com for more info.',
                'reviewer_note' => 'Classic phishing pattern with multiple red flags. Rejected.',
            ],
            [
                'title'         => 'Get rich quick — legitimate opportunity',
                'content'       => 'This is a real opportunity to earn passive income fast. Not a scam. The system uses a proprietary algorithm to generate returns. Complete fake reviews to boost ratings. Urgent: limited slots.',
                'reviewer_note' => 'Multiple policy violations including fake review solicitation.',
            ],
        ];

        foreach ($items as $data) {
            $assessment = $this->heuristic->analyze($data['title'], $data['content']);
            Item::create([
                'title'            => $data['title'],
                'content'          => $data['content'],
                'status'           => 'rejected',
                'risk_score'       => $assessment['risk_score'],
                'suggested_action' => $assessment['suggested_action'],
                'flags'            => $assessment['flags'],
                'reviewer_note'    => $data['reviewer_note'],
                'reviewed_at'      => now()->subHours(rand(1, 72)),
            ]);
        }
    }
}
