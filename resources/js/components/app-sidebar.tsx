import { Link, usePage } from '@inertiajs/react';
import {
    Calendar,
    CalendarRange,
    LayoutGrid,
    Shield,
    UserCog,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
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
        title: 'Stats',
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
                <p className="text-muted-foreground px-2 pb-1 text-xs group-data-[collapsible=icon]:hidden">
                    Created by Farhan
                </p>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
