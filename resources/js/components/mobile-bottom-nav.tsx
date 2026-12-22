import { Link, usePage } from '@inertiajs/react';
import {
    Calendar,
    CalendarRange,
    LayoutGrid,
    Shield,
    UserCog,
} from 'lucide-react';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { cn } from '@/lib/utils';
import { home } from '@/routes';
import { index as fixturesIndex } from '@/routes/fixtures';

type NavItem = {
    title: string;
    href: string | ReturnType<typeof fixturesIndex>;
    icon: typeof LayoutGrid;
    startsWith: boolean;
};

const managerNavItems: NavItem[] = [
    {
        title: 'Fixtures',
        href: fixturesIndex(),
        icon: Calendar,
        startsWith: true,
    },
    {
        title: 'Seasons',
        href: '/seasons',
        icon: CalendarRange,
        startsWith: true,
    },
    {
        title: 'Stats',
        href: home(),
        icon: LayoutGrid,
        startsWith: false,
    },
    {
        title: 'Teams',
        href: '/teams',
        icon: Shield,
        startsWith: true,
    },
];

const superAdminNavItems: NavItem[] = [
    ...managerNavItems,
    {
        title: 'Users',
        href: '/admin/users',
        icon: UserCog,
        startsWith: true,
    },
].sort((left, right) => left.title.localeCompare(right.title));

export function MobileBottomNav() {
    const { currentUrl, isCurrentUrl } = useCurrentUrl();
    const { auth } = usePage().props;
    const navItems =
        auth.user?.role === 'super_admin'
            ? superAdminNavItems
            : managerNavItems;

    return (
        <nav
            className="border-border bg-background/95 supports-[backdrop-filter]:bg-background/80 fixed inset-x-0 bottom-0 z-50 border-t pb-[calc(env(safe-area-inset-bottom,0px)+0.75rem)] backdrop-blur md:hidden"
            aria-label="Main navigation"
        >
            <div
                className={cn(
                    'mx-auto grid max-w-lg',
                    navItems.length === 5 ? 'grid-cols-5' : 'grid-cols-4',
                )}
            >
                {navItems.map((item) => {
                    const active =
                        item.title === 'Stats'
                            ? currentUrl === '/'
                            : isCurrentUrl(
                                  item.href,
                                  currentUrl,
                                  item.startsWith,
                              );

                    const Icon = item.icon;

                    return (
                        <Link
                            key={item.title}
                            href={item.href}
                            prefetch
                            className={cn(
                                'flex min-h-14 flex-col items-center justify-center gap-0.5 px-1 py-2 text-[11px] font-medium transition-colors sm:text-xs',
                                active
                                    ? 'text-primary'
                                    : 'text-muted-foreground hover:text-foreground',
                            )}
                        >
                            <Icon
                                className={cn(
                                    'size-5',
                                    active && 'stroke-[2.5]',
                                )}
                                aria-hidden
                            />
                            <span className="truncate">{item.title}</span>
                        </Link>
                    );
                })}
            </div>
        </nav>
    );
}
