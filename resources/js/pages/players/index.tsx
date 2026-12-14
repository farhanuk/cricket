import { Head } from '@inertiajs/react';
import { PlayerRoster, type RosterPlayer } from '@/components/player-roster';
import { index } from '@/routes/players';

type PageProps = {
    players: RosterPlayer[];
};

export default function PlayersIndex({ players }: PageProps) {
    return (
        <>
            <Head title="Players" />

            <PlayerRoster
                players={players}
                storeUrl="/players"
                playerUrl={(playerId) => `/players/${playerId}`}
                title="Players"
            />
        </>
    );
}

PlayersIndex.layout = {
    breadcrumbs: [
        {
            title: 'Players',
            href: index(),
        },
    ],
};
