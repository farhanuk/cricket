type SitePageProps = {
    fixture?: { match_label?: string } | null;
    team?: { name?: string } | null;
};

export function sitePageTitle(component: string, props: SitePageProps): string {
    const matchLabel = props.fixture?.match_label;

    switch (component) {
        case 'public/home':
            return 'Stats';
        case 'teams/index':
            return 'Teams';
        case 'teams/players':
            return props.team?.name ?? 'Players';
        case 'fixtures/index':
            return 'Fixtures';
        case 'fixtures/create':
            return 'New fixture';
        case 'fixtures/edit':
            return matchLabel ? `Edit ${matchLabel}` : 'Edit fixture';
        case 'fixtures/pairs':
            return matchLabel
                ? `Batting pairs · ${matchLabel}`
                : 'Batting pairs';
        case 'match/index':
        case 'match/scorecard':
        case 'public/scorecard':
            return matchLabel ?? 'Scorecard';
        case 'scoring/index':
            return matchLabel ?? 'Score';
        case 'seasons/index':
            return 'Seasons';
        case 'admin/users/index':
            return 'Users';
        case 'settings/profile':
            return 'Profile';
        case 'settings/security':
            return 'Security';
        case 'settings/appearance':
            return 'Appearance';
        default:
            return '';
    }
}
