import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { PlayerRoster, type RosterPlayer } from '@/components/player-roster';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';

type Team = {
    id: number;
    name: string;
    short_name: string | null;
    is_primary: boolean;
};

type PageProps = {
    team: Team;
    players: RosterPlayer[];
};

export default function TeamPlayers({ team, players }: PageProps) {
    return (
        <>
            <Head title={`${team.name} — Roster`} />

            <PlayerRoster
                players={players}
                storeUrl={`/teams/${team.id}/players`}
                playerUrl={(playerId) =>
                    `/teams/${team.id}/players/${playerId}`
                }
                title={team.name}
                description={
                    team.short_name
                        ? `Team roster (${team.short_name})`
                        : 'Team roster'
                }
                emptyDescription={`Add your first player to ${team.name}'s roster.`}
                headerBefore={
                    <div className="flex items-center gap-3">
                        <Button variant="ghost" size="sm" asChild>
                            <Link href="/teams">
                                <ArrowLeft className="size-4" />
                                Back to teams
                            </Link>
                        </Button>
                        {team.is_primary && (
                            <Badge variant="default">Primary team</Badge>
                        )}
                    </div>
                }
            />
        </>
    );
}

TeamPlayers.layout = {
    breadcrumbs: [
        {
            title: 'Teams',
            href: '/teams',
        },
        {
            title: 'Roster',
            href: '/teams',
        },
    ],
};
