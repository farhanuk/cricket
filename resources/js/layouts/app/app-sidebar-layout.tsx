import { AppContent } from '@/components/app-content';
import { AppShell } from '@/components/app-shell';
import { AppSidebar } from '@/components/app-sidebar';
import { MobileBottomNav } from '@/components/mobile-bottom-nav';
import SiteHeader from '@/components/site-header';
import type { AppLayoutProps } from '@/types';

export default function AppSidebarLayout({ children }: AppLayoutProps) {
    return (
        <AppShell variant="sidebar">
            <AppSidebar />
            <AppContent
                variant="sidebar"
                className="min-w-0 overflow-x-clip pb-[calc(3.5rem+0.75rem+env(safe-area-inset-bottom,0px))] md:pb-0"
            >
                <SiteHeader variant="app" />
                {children}
            </AppContent>
            <MobileBottomNav />
        </AppShell>
    );
}
