import { Head, Link, router, usePage } from '@inertiajs/react';
import { Moon, Sun } from 'lucide-react';
import type { ReactNode } from 'react';
import PublicStumpsMark from '@/components/public-stumps-mark';
import { useAppearance } from '@/hooks/use-appearance';
import '../../css/public.css';

type Option = {
    id: number;
    name: string;
};

type PublicPageProps = {
    name?: string;
    auth?: {
        user?: unknown;
        can_manage?: boolean;
    };
    seasons?: Option[];
    teams?: Option[];
    selectedSeasonId?: number | null;
    selectedTeamId?: number | null;
};

function visitPublic(params: { season: string; team: string }) {
    const query: Record<string, string> = {};

    if (params.season !== 'all') {
        query.season = params.season;
    } else {
        query.season = 'all';
    }

    if (params.team !== 'all') {
        query.team = params.team;
    } else {
        query.team = 'all';
    }

    router.get('/', query, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

export default function PublicLayout({ children }: { children: ReactNode }) {
    const { auth, seasons, teams, selectedSeasonId, selectedTeamId } =
        usePage<PublicPageProps>().props;
    const { resolvedAppearance, updateAppearance } = useAppearance();
    const canManage = Boolean(auth?.can_manage);
    const showFilters = Array.isArray(seasons) && Array.isArray(teams);

    const seasonValue =
        selectedSeasonId === null || selectedSeasonId === undefined
            ? 'all'
            : String(selectedSeasonId);
    const teamValue =
        selectedTeamId === null || selectedTeamId === undefined
            ? 'all'
            : String(selectedTeamId);

    return (
        <div className="public-shell">
            <Head>
                <meta
                    head-key="robots"
                    name="robots"
                    content="noindex, nofollow"
                />
            </Head>

            <header className="public-masthead">
                <div className="public-wrap public-masthead__inner">
                    <Link href="/" className="public-brand">
                        <PublicStumpsMark className="public-brand__mark" />
                        <span className="public-brand__text">
                            <span className="public-brand__wordmark">
                                Stumped
                            </span>
                            <span className="public-brand__sub">
                                Indoor cricket
                            </span>
                        </span>
                    </Link>

                    <div className="public-controls">
                        {showFilters && (
                            <>
                                <select
                                    className="public-select"
                                    aria-label="Team"
                                    value={teamValue}
                                    onChange={(event) => {
                                        visitPublic({
                                            season: seasonValue,
                                            team: event.target.value,
                                        });
                                    }}
                                >
                                    <option value="all">All teams</option>
                                    {teams.map((team) => (
                                        <option
                                            key={team.id}
                                            value={String(team.id)}
                                        >
                                            {team.name}
                                        </option>
                                    ))}
                                </select>

                                <select
                                    className="public-select"
                                    aria-label="Season"
                                    value={seasonValue}
                                    onChange={(event) => {
                                        visitPublic({
                                            season: event.target.value,
                                            team: teamValue,
                                        });
                                    }}
                                >
                                    <option value="all">All seasons</option>
                                    {seasons.map((season) => (
                                        <option
                                            key={season.id}
                                            value={String(season.id)}
                                        >
                                            {season.name}
                                        </option>
                                    ))}
                                </select>
                            </>
                        )}

                        <button
                            type="button"
                            className="public-theme-toggle"
                            aria-label={
                                resolvedAppearance === 'dark'
                                    ? 'Switch to light mode'
                                    : 'Switch to dark mode'
                            }
                            onClick={() => {
                                updateAppearance(
                                    resolvedAppearance === 'dark'
                                        ? 'light'
                                        : 'dark',
                                );
                            }}
                        >
                            {resolvedAppearance === 'dark' ? <Sun /> : <Moon />}
                        </button>

                        {canManage && (
                            <Link
                                href="/dashboard"
                                className="public-dash-link"
                            >
                                Dashboard
                            </Link>
                        )}
                    </div>
                </div>
            </header>

            <main className="public-wrap public-main">{children}</main>

            <footer className="public-footer">
                <div className="public-wrap public-footer__inner">
                    <span>Stumped · indoor cricket stats</span>
                </div>
            </footer>
        </div>
    );
}
