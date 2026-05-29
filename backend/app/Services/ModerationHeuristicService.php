<?php

namespace App\Services;

use App\Enums\SuggestedAction;

/**
 * ModerationHeuristicService
 *
 * Inspects item title and content and returns a risk assessment.
 *
 * Design goal: each rule is a self-contained private method.
 * Adding a new rule = adding one new method + registering it in $this->rules().
 * No large if/else chains. The scoring logic is centralized in analyze().
 *
 * Return shape:
 *   [
 *     'risk_score'       => int (0–100),
 *     'flags'            => string[],
 *     'suggested_action' => SuggestedAction,
 *   ]
 */
class ModerationHeuristicService
{
    // Thresholds for suggested action
    private const REJECT_THRESHOLD = 70;
    private const REVIEW_THRESHOLD = 40;

    /**
     * Analyze an item and return heuristic results.
     *
     * @param string $title
     * @param string $content
     * @return array{risk_score: int, flags: string[], suggested_action: SuggestedAction}
     */
    public function analyze(string $title, string $content): array
    {
        $totalScore = 0;
        $flags = [];

        // Run every registered rule and aggregate score + flags.
        foreach ($this->rules() as $rule) {
            $result = $rule($title, $content);

            if ($result['score'] > 0) {
                $totalScore += $result['score'];
            }

            if (!empty($result['flag'])) {
                $flags[] = $result['flag'];
            }
        }

        // Cap score at 100.
        $riskScore = min($totalScore, 100);

        return [
            'risk_score'       => $riskScore,
            'flags'            => array_values(array_unique($flags)),
            'suggested_action' => $this->suggestAction($riskScore),
        ];
    }

    /**
     * All registered heuristic rules.
     *
     * Each rule is a closure that receives ($title, $content) and returns:
     *   ['score' => int, 'flag' => string|null]
     *
     * To add a new rule: add a new closure here (or extract to a private method).
     *
     * @return array<callable>
     */
    private function rules(): array
    {
        return [
            fn ($title, $content) => $this->checkSuspiciousKeywords($title, $content),
            fn ($title, $content) => $this->checkShortContent($content),
            fn ($title, $content) => $this->checkMultipleLinks($content),
            fn ($title, $content) => $this->checkAllCapsTitle($title),
        ];
    }

    // -------------------------------------------------------------------------
    // Individual rules
    // -------------------------------------------------------------------------

    /**
     * Flag content containing keywords commonly associated with spam or scams.
     * Score: +20 per unique keyword found, capped at +40 per item.
     */
    private function checkSuspiciousKeywords(string $title, string $content): array
    {
        $keywords = ['spam', 'scam', 'fraud', 'fake', 'urgent', 'phishing'];
        $text = strtolower($title . ' ' . $content);
        $found = 0;

        foreach ($keywords as $keyword) {
            if (str_contains($text, $keyword)) {
                $found++;
            }
        }

        if ($found === 0) {
            return ['score' => 0, 'flag' => null];
        }

        return [
            'score' => min($found * 20, 40),
            'flag'  => 'suspicious_keyword',
        ];
    }

    /**
     * Flag very short content — likely low-effort or incomplete submissions.
     * Score: +15 if content is under 20 characters.
     */
    private function checkShortContent(string $content): array
    {
        if (mb_strlen(trim($content)) >= 20) {
            return ['score' => 0, 'flag' => null];
        }

        return ['score' => 15, 'flag' => 'low_information'];
    }

    /**
     * Flag content containing two or more URLs — a common pattern in link-spam.
     * Score: +25 if 2+ URLs detected.
     */
    private function checkMultipleLinks(string $content): array
    {
        $count = preg_match_all('/https?:\/\/\S+/i', $content, $matches);

        if ($count < 2) {
            return ['score' => 0, 'flag' => null];
        }

        return ['score' => 25, 'flag' => 'multiple_links'];
    }

    /**
     * Flag titles written entirely in uppercase — aggressive or shouting tone.
     * Score: +10 for all-caps title (min 4 characters, ignoring digits/punctuation).
     */
    private function checkAllCapsTitle(string $title): array
    {
        $letters = preg_replace('/[^a-zA-Z]/', '', $title);

        if (mb_strlen($letters) < 4) {
            return ['score' => 0, 'flag' => null];
        }

        if ($letters !== strtoupper($letters)) {
            return ['score' => 0, 'flag' => null];
        }

        return ['score' => 10, 'flag' => 'aggressive_formatting'];
    }

    // -------------------------------------------------------------------------
    // Score → action mapping
    // -------------------------------------------------------------------------

    /**
     * Map a numeric risk score to a human-readable suggested action.
     */
    private function suggestAction(int $score): SuggestedAction
    {
        if ($score >= self::REJECT_THRESHOLD) {
            return SuggestedAction::REJECT;
        }

        if ($score >= self::REVIEW_THRESHOLD) {
            return SuggestedAction::REVIEW;
        }

        return SuggestedAction::APPROVE;
    }
}
