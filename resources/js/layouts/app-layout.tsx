import { FlashToaster } from '@/components/flash-toaster';
import { PanelViewProvider } from '@/contexts/panel-view-context';
import AppLayoutTemplate from '@/layouts/app/app-sidebar-layout';
import { type BreadcrumbItem } from '@/types';
import { type ReactNode } from 'react';

interface AppLayoutProps {
    children: ReactNode;
    breadcrumbs?: BreadcrumbItem[];
}

export default ({ children, breadcrumbs, ...props }: AppLayoutProps) => (
    <PanelViewProvider>
        <AppLayoutTemplate breadcrumbs={breadcrumbs} {...props}>
            <FlashToaster />
            {children}
        </AppLayoutTemplate>
    </PanelViewProvider>
);
