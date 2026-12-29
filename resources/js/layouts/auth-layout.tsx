import AuthLayoutTemplate from '@/layouts/auth/auth-product-layout';
import type { AuthLayoutProps } from '@/types';

export default function AuthLayout({
    title = '',
    description = '',
    panel,
    children,
}: AuthLayoutProps) {
    return (
        <AuthLayoutTemplate
            title={title}
            description={description}
            panel={panel}
        >
            {children}
        </AuthLayoutTemplate>
    );
}
