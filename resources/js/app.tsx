import { createInertiaApp, router } from '@inertiajs/react';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import AdminLayout from '@/layouts/admin/layout';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import PublicLayout from '@/layouts/public-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { applyBrandTheme } from '@/lib/brand-theme';
import { initializeInstallableApp } from '@/lib/install-app';
import type { Brand } from '@/types';

void createInertiaApp({
    title: (title, page) => {
        const brandName = (page.props.brand as Brand | undefined)?.name ?? '';

        return title && brandName
            ? `${title} - ${brandName}`
            : title || brandName;
    },
    layout: (name) => {
        switch (true) {
            case name === 'welcome':
                return null;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('public/') || name.includes('/public/'):
                return PublicLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            case name.includes('/admin/'):
                return [AppLayout, AdminLayout];
            default:
                return AppLayout;
        }
    },
    strictMode: true,
    withApp(app) {
        return (
            <TooltipProvider delayDuration={0}>
                {app}
                <Toaster />
            </TooltipProvider>
        );
    },
    progress: {
        color: '#4B5563',
    },
});

// This will set light / dark mode on load...
initializeTheme();

initializeInstallableApp();

// Brand colours saved in the admin panel apply without a reload (TASK-0022):
// on every visit, and on a save that redirects back to the same page, where
// `navigate` does not fire.
router.on('navigate', (event) => {
    applyBrandTheme(event.detail.page.props.brand?.themeCss);
});
router.on('success', (event) => {
    applyBrandTheme(event.detail.page.props.brand?.themeCss);
});
