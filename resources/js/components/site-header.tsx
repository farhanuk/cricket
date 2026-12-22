import { Link, usePage } from '@inertiajs/react';
import { LogIn, Moon, Sun } from 'lucide-react';
import PublicHomeFilters from '@/components/public-home-filters';
import PublicStumpsMark from '@/components/public-stumps-mark';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { useAppearance } from '@/hooks/use-appearance';
import { sitePageTitle } from '@/lib/site-page-title';
import { login } from '@/routes';

type Option = {
    id: number;
    name: string;
};

type SiteHeaderProps = {
    variant: 'app' | 'public';
};

type SiteHeaderPageProps = {
    auth?: {
        user?: { role?: string } | null;
    };
    seasons?: Option[];
    teams?: Option[];
    selectedSeasonId?: number | null;
    selectedTeamId?: number | null;
    fixture?: { match_label?: string } | null;
    team?: { name?: string } | null;
};

export default function SiteHeader({ variant }: SiteHeaderProps) {
    const page = usePage<SiteHeaderPageProps>();
    const { seasons, teams, selectedSeasonId, selectedTeamId, auth } =
        page.props;
    const { resolvedAppearance, updateAppearance } = useAppearance();
    const pageName = sitePageTitle(page.component, page.props);
    const showFilters = Array.isArray(seasons) && Array.isArray(teams);
    const allowAllSeasons = !auth?.user || auth.user.role === 'super_admin';
    const showLogin = !auth?.user;

    return (
        <header className="site-header">
            <div className="site-header__bar">
                {variant === 'app' ? (
                    <SidebarTrigger className="-ml-1" />
                ) : null}

                <div className="site-header__identity">
                    <div className="site-header__brand-row">
                        <Link href="/" className="site-header__brand">
                            <PublicStumpsMark className="site-header__mark" />
                            <span className="site-header__wordmark">
                                Stumped
                            </span>
                        </Link>

                        <div className="site-header__actions">
                            {showLogin ? (
                                <Link
                                    href={login()}
                                    className="site-header__login"
                                    aria-label="Log in"
                                >
                                    <LogIn />
                                </Link>
                            ) : null}

                            {variant === 'public' ? (
                                <button
                                    type="button"
                                    className="site-header__theme"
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
                                    {resolvedAppearance === 'dark' ? (
                                        <Sun />
                                    ) : (
                                        <Moon />
                                    )}
                                </button>
                            ) : null}
                        </div>
                    </div>

                    {pageName !== '' ? (
                        <p className="site-header__page">{pageName}</p>
                    ) : null}
                </div>
            </div>

            {showFilters ? (
                <div className="site-header__filters">
                    <PublicHomeFilters
                        seasons={seasons}
                        teams={teams}
                        selectedSeasonId={selectedSeasonId ?? null}
                        selectedTeamId={selectedTeamId ?? null}
                        allowAllSeasons={allowAllSeasons}
                        className="site-header__filter-controls"
                    />
                </div>
            ) : null}
        </header>
    );
}
