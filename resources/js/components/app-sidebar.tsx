import { Link, usePage } from '@inertiajs/react';
import {
    BarChart3,
    BookOpen,
    Calendar,
    CalendarRange,
    FolderGit2,
    LayoutGrid,
    Shield,
    UserCog,
    Users,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavFooter } from '@/components/nav-footer';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import { index as fixturesIndex } from '@/routes/fixtures';
import { index as playersIndex } from '@/routes/players';
import type { NavItem } from '@/types';

const mainNavItems: NavItem[] = [
    {
        title: 'Dashboard',
        href: dashboard(),
        icon: LayoutGrid,
    },
    {
        title: 'Teams',
        href: '/teams',
        icon: Shield,
    },
    {
        title: 'Players',
        href: playersIndex(),
        icon: Users,
    },
    {
        title: 'Fixtures',
        href: fixturesIndex(),
        icon: Calendar,
    },
    {
        title: 'Stats',
        href: '/stats',
        icon: BarChart3,
    },
];

const footerNavItems: NavItem[] = [
    {
        title: 'Repository',
        href: 'https://github.com/laravel/react-starter-kit',
        icon: FolderGit2,
    },
    {
        title: 'Documentation',
        href: 'https://laravel.com/docs/starter-kits#react',
        icon: BookOpen,
    },
];

export function AppSidebar() {
    const { auth } = usePage().props;

    const items: NavItem[] =
        auth.user?.role === 'super_admin'
            ? [
                  ...mainNavItems,
                  {
                      title: 'Seasons',
                      href: '/seasons',
                      icon: CalendarRange,
                  },
                  {
                      title: 'Users',
                      href: '/admin/users',
                      icon: UserCog,
                  },
              ]
            : mainNavItems;

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={dashboard()} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={items} />
            </SidebarContent>

            <SidebarFooter>
                <NavFooter items={footerNavItems} className="mt-auto" />
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
