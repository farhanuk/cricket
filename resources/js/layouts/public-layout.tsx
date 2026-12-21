import { Head, Link, usePage } from '@inertiajs/react';
import { Moon, Sun } from 'lucide-react';
import type { ReactNode } from 'react';
import PublicHomeFilters from '@/components/public-home-filters';
import PublicStumpsMark from '@/components/public-stumps-mark';
import { useAppearance } from '@/hooks/use-appearance';
import '../../css/public.css';

type Option = {
    id: number;
    name: string;
};

type PublicPageProps = {
    name?: string;
    seasons?: Option[];
    teams?: Option[];
    selectedSeasonId?: number | null;
    selectedTeamId?: number | null;
};

export default function PublicLayout({ children }: { children: ReactNode }) {
    const { seasons, teams, selectedSeasonId, selectedTeamId } =
        usePage<PublicPageProps>().props;
    const { resolvedAppearance, updateAppearance } = useAppearance();
    const showFilters = Array.isArray(seasons) && Array.isArray(teams);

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
                        {showFilters ? (
                            <PublicHomeFilters
                                seasons={seasons}
                                teams={teams}
                                selectedSeasonId={selectedSeasonId ?? null}
                                selectedTeamId={selectedTeamId ?? null}
                                allowAllSeasons
                            />
                        ) : null}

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
