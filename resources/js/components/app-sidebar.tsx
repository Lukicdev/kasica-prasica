import { Link, router } from '@inertiajs/react';
import {
    ChartColumn,
    Gem,
    Landmark,
    LayoutGrid,
    PiggyBank,
    Receipt,
    Tags,
    Wallet,
} from 'lucide-react';
import { useEffect } from 'react';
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
    useSidebar,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import { index as accounts } from '@/routes/accounts';
import { index as assets } from '@/routes/assets';
import { index as budget } from '@/routes/budgets';
import { index as categories } from '@/routes/categories';
import { index as insights } from '@/routes/insights';
import { index as loans } from '@/routes/loans';
import { index as transactions } from '@/routes/transactions';
import type { NavItem } from '@/types';

const mainNavItems: NavItem[] = [
    {
        title: 'Overview',
        href: dashboard(),
        icon: LayoutGrid,
    },
    {
        title: 'Transactions',
        href: transactions(),
        icon: Receipt,
    },
    {
        title: 'Insights',
        href: insights(),
        icon: ChartColumn,
    },
    {
        title: 'Budgets',
        href: budget(),
        icon: PiggyBank,
    },
    {
        title: 'Accounts',
        href: accounts(),
        icon: Wallet,
    },
    {
        title: 'Assets',
        href: assets(),
        icon: Gem,
    },
    {
        title: 'Loans',
        href: loans(),
        icon: Landmark,
    },
    {
        title: 'Categories',
        href: categories(),
        icon: Tags,
    },
];

export function AppSidebar() {
    const { setOpenMobile } = useSidebar();

    useEffect(() => {
        return router.on('success', () => {
            setOpenMobile(false);
        });
    }, [setOpenMobile]);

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
                <NavMain items={mainNavItems} />
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
