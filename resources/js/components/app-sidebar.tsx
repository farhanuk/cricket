import { Link, usePage } from '@inertiajs/react';
import {
    BookOpen,
    Calendar,
    CalendarRange,
    FolderGit2,
    LayoutGrid,
    Shield,
    UserCog,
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
import { home } from '@/routes';
import { index as fixturesIndex } from '@/routes/fixtures';
import type { NavItem } from '@/types';

const mainNavItems: NavItem[] = [
    {
        title: 'Home',
        href: home(),
        icon: LayoutGrid,
    },
    {
        title: 'Teams',
        href: '/teams',
        icon: Shield,
    },
    {
        title: 'Fixtures',
        href: fixturesIndex(),
        icon: Calendar,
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
            : [
                  ...mainNavItems,
                  {
                      title: 'Seasons',
                      href: '/seasons',
                      icon: CalendarRange,
                  },
              ];

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={home()} prefetch>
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
