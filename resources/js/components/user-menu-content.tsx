import { DropdownMenuGroup, DropdownMenuItem, DropdownMenuLabel, DropdownMenuSeparator } from '@/components/ui/dropdown-menu';
import { UserInfo } from '@/components/user-info';
import { useMobileNavigation } from '@/hooks/use-mobile-navigation';
import { type User } from '@/types';
import { Link, router } from '@inertiajs/react';
import { LogOut, Settings, ShieldCheck } from 'lucide-react';

interface UserMenuContentProps {
    user: User;
}

function getTrustTierLabel(score: number): string {
    if (score >= 75) {
        return 'Trusted';
    }
    if (score >= 30) {
        return 'Partially Trusted';
    }
    return 'Untrusted';
}

export function UserMenuContent({ user }: UserMenuContentProps) {
    const cleanup = useMobileNavigation();
    const trustLevel = typeof user.trust_level === 'number' ? user.trust_level : 0;

    const handleLogout = () => {
        cleanup();
        router.flushAll();
    };

    return (
        <>
            <DropdownMenuLabel className="p-0 font-normal">
                <div className="flex items-center gap-2 px-1 py-1.5 text-left text-sm">
                    <UserInfo user={user} showEmail={true} />
                </div>
                <div className="mx-1 mb-1.5 flex items-center justify-between rounded-md bg-muted/60 px-2 py-1 text-xs">
                    <span className="inline-flex items-center gap-1 text-muted-foreground">
                        <ShieldCheck className="h-3.5 w-3.5 text-emerald-600" />
                        Trust Level
                    </span>
                    <span className="font-medium">
                        {trustLevel} · {getTrustTierLabel(trustLevel)}
                    </span>
                </div>
            </DropdownMenuLabel>
            <DropdownMenuSeparator />
            <DropdownMenuGroup>
                <DropdownMenuItem asChild>
                    <Link className="block w-full" href={route('profile.edit')} as="button" prefetch onClick={cleanup}>
                        <Settings className="mr-2" />
                        Settings
                    </Link>
                </DropdownMenuItem>
            </DropdownMenuGroup>
            <DropdownMenuSeparator />
            <DropdownMenuItem asChild>
                <Link className="block w-full" method="post" href={route('logout')} as="button" onClick={handleLogout}>
                    <LogOut className="mr-2" />
                    Log out
                </Link>
            </DropdownMenuItem>
        </>
    );
}
