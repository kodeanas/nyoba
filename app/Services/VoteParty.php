<?php

namespace App\Services;

/**
 * Data Vote Party. Angka vote (current/target) asli dari plugin EvertaleWebStatistic lewat ServerStatus.
 * Hadiah voter dan "baru saja vote" MASIH DUMMY — plugin belum mengirim data itu.
 */
class VoteParty
{
    public function __construct(private ServerStatus $serverStatus) {}

    /**
     * @return array{isAvailable: bool, current: int, target: int, isReached: bool, percent: int, remaining: int, voterRewards: list<string>, recentVoters: list<string>}
     */
    public function status(): array
    {
        $voteParty = $this->serverStatus->voteParty();
        $current = $voteParty['current'] ?? 0;
        $target = $voteParty['required'] ?? 0;

        return [
            'isAvailable' => $voteParty !== null,
            'current' => $current,
            'target' => $target,
            'isReached' => $target > 0 && $current >= $target,
            'percent' => $target > 0 ? (int) min(100, round($current / $target * 100)) : 0,
            'remaining' => max(0, $target - $current),
            'voterRewards' => ['$10.000 Balance', 'Vote Crate Key', '2x XP 30 menit', 'Kit Voter'],
            'recentVoters' => ['Steve', 'Alex', 'NalaBlu', 'FajarMC', 'AyuChan'],
        ];
    }
}
