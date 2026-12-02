<?php

namespace App\Services;

/**
 * Data Vote Party. MASIH DUMMY STATIS — nanti diganti data dari plugin vote di server Minecraft
 * (vote masuk ke server lewat Votifier, website belum menerima datanya).
 */
class VoteParty
{
    /**
     * @return array{current: int, target: int, isReached: bool, percent: int, remaining: int, voterRewards: list<string>, recentVoters: list<string>}
     */
    public function status(): array
    {
        $current = 73;
        $target = 100;

        return [
            'current' => $current,
            'target' => $target,
            'isReached' => $current >= $target,
            'percent' => (int) min(100, round($current / $target * 100)),
            'remaining' => max(0, $target - $current),
            'voterRewards' => ['$10.000 Balance', 'Vote Crate Key', '2x XP 30 menit', 'Kit Voter'],
            'recentVoters' => ['Steve', 'Alex', 'NalaBlu', 'FajarMC', 'AyuChan'],
        ];
    }
}
