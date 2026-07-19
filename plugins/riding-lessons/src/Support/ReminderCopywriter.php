<?php

namespace Plugins\RidingLessons\Support;

/**
 * Friendly Swiss German copy for the daily review reminder.
 */
class ReminderCopywriter
{
    /** @return array{title: string, body: string} */
    public function dailyReminder(int $lessonCount, int $streak): array
    {
        $lektione = $lessonCount === 1 ? '1 Lektion' : "{$lessonCount} Lektione";

        $bodies = [
            "Hoi! 🐴 {$lektione} hüt — 2 Minute, denn bisch fertig.",
            "Churz dry wische: {$lektione} warted uf dis Okay. 🐎",
            "{$lektione} zum Beurteile — de Rest macht Gäld für di. ✨",
            "No schnell {$lektione} dureluege, denn isch Füürabig. 🌙",
        ];

        $body = $bodies[now()->dayOfYear % count($bodies)];

        if ($streak > 1) {
            $body .= " 🔥 {$streak} Täg am Stück!";
        }

        return [
            'title' => 'Reitstunde',
            'body' => $body,
        ];
    }
}
