import { router } from '@inertiajs/react';

type Option = {
    id: number;
    name: string;
};

type PublicHomeFiltersProps = {
    seasons: Option[];
    teams: Option[];
    selectedSeasonId: number | null;
    selectedTeamId: number | null;
    allowAllSeasons?: boolean;
    className?: string;
};

function visitHome(params: { season: string; team: string }) {
    const query: Record<string, string> = {
        season: params.season,
        team: params.team,
    };

    router.get('/', query, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

export default function PublicHomeFilters({
    seasons,
    teams,
    selectedSeasonId,
    selectedTeamId,
    allowAllSeasons = true,
    className = 'public-controls',
}: PublicHomeFiltersProps) {
    if (seasons.length === 0 && teams.length === 0) {
        return null;
    }

    const seasonValue =
        selectedSeasonId === null || selectedSeasonId === undefined
            ? 'all'
            : String(selectedSeasonId);
    const teamValue =
        selectedTeamId === null || selectedTeamId === undefined
            ? 'all'
            : String(selectedTeamId);

    return (
        <div className={className}>
            <select
                className="public-select"
                aria-label="Team"
                value={teamValue}
                onChange={(event) => {
                    visitHome({
                        season: seasonValue,
                        team: event.target.value,
                    });
                }}
            >
                <option value="all">All teams</option>
                {teams.map((team) => (
                    <option key={team.id} value={String(team.id)}>
                        {team.name}
                    </option>
                ))}
            </select>

            <select
                className="public-select"
                aria-label="Season"
                value={seasonValue}
                onChange={(event) => {
                    visitHome({
                        season: event.target.value,
                        team: teamValue,
                    });
                }}
            >
                {allowAllSeasons ? (
                    <option value="all">All seasons</option>
                ) : null}
                {seasons.map((season) => (
                    <option key={season.id} value={String(season.id)}>
                        {season.name}
                    </option>
                ))}
            </select>
        </div>
    );
}
