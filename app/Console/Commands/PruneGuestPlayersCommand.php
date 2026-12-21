<?php

namespace App\Console\Commands;

use App\Models\Delivery;
use App\Models\Player;
use Illuminate\Console\Command;

class PruneGuestPlayersCommand extends Command
{
    protected $signature = 'guests:prune';

    protected $description = 'Delete guest players that are not referenced by any delivery';

    public function handle(): int
    {
        $referencedIds = Delivery::query()
            ->select('striker_id as player_id')
            ->whereNotNull('striker_id')
            ->union(
                Delivery::query()
                    ->select('bowler_id as player_id')
                    ->whereNotNull('bowler_id'),
            );

        $deleted = Player::query()
            ->where('is_guest', true)
            ->whereNotIn('id', $referencedIds)
            ->forceDelete();

        $this->info("Deleted {$deleted} unreferenced guest player(s).");

        return self::SUCCESS;
    }
}
