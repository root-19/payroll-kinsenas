import { Link, usePage } from '@inertiajs/react';
import {
    Banknote,
    BriefcaseBusiness,
    Building2,
    CalendarClock,
    CalendarDays,
    CalendarOff,
    ClipboardCheck,
    CalendarRange,
    Clock,
    FileSpreadsheet,
    FileText,
    FileUp,
    Fingerprint,
    HandCoins,
    Hourglass,
    Inbox,
    Landmark,
    LayoutGrid,
    MapPin,
    Network,
    ReceiptText,
    Scale,
    ScrollText,
    SlidersHorizontal,
    UserCog,
    Users,
    Wallet,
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
import { dashboard } from '@/routes';
import { show as dailyAttendance } from '@/routes/attendance/daily';
import { index as overtime } from '@/routes/attendance/overtime';
import { index as attendanceReports } from '@/routes/attendance/reports';
import { index as shiftAssignments } from '@/routes/attendance/shifts';
import { index as timeClockLog } from '@/routes/attendance/time-clock';
import { index as auditLogs } from '@/routes/audit-logs';
import { index as bankTransactions } from '@/routes/bank-recon';
import { index as bankStatements } from '@/routes/bank-recon/statements';
import { index as departments } from '@/routes/company/departments';
import { index as holidays } from '@/routes/company/holidays';
import { index as leaveTypes } from '@/routes/company/leave-types';
import { edit as payrollSchedule } from '@/routes/company/payroll-schedule';
import { index as positions } from '@/routes/company/positions';
import { edit as companyProfile } from '@/routes/company/profile';
import { index as salaryGrades } from '@/routes/company/salary-grades';
import { edit as timeClock } from '@/routes/company/time-clock';
import { index as workShifts } from '@/routes/company/work-shifts';
import { index as employees } from '@/routes/employees';
import { calendar as leaveCalendar } from '@/routes/leave';
import { index as leaveBalances } from '@/routes/leave/balances';
import { index as leaveRequests } from '@/routes/leave/requests';
import { index as loans } from '@/routes/payroll/loans';
import { index as payItems } from '@/routes/payroll/pay-items';
import { index as payrollRuns } from '@/routes/payroll/runs';
import { edit as payrollSettings } from '@/routes/payroll/settings';
import { index as reports } from '@/routes/reports';
import type { NavItem } from '@/types';

const mainNavItems: NavItem[] = [
    { title: 'Dashboard', href: dashboard(), icon: LayoutGrid },
    { title: 'Employees', href: employees(), icon: Users },
    { title: 'Reports', href: reports(), icon: FileText },
    { title: 'Audit Logs', href: auditLogs(), icon: ScrollText },
];

const bankRecordNavItems: NavItem[] = [
    { title: 'Transactions', href: bankTransactions(), icon: Landmark },
    { title: 'Upload statement', href: bankStatements(), icon: FileUp },
];

const attendanceNavItems: NavItem[] = [
    {
        title: 'Daily Attendance',
        href: dailyAttendance(),
        icon: ClipboardCheck,
    },
    { title: 'Time Clock Log', href: timeClockLog(), icon: Fingerprint },
    { title: 'Overtime', href: overtime(), icon: Hourglass },
    { title: 'Shift Assignment', href: shiftAssignments(), icon: UserCog },
    {
        title: 'Attendance Reports',
        href: attendanceReports(),
        icon: FileSpreadsheet,
    },
];

const leaveNavItems = (pending: number): NavItem[] => [
    {
        title: 'Leave Requests',
        href: leaveRequests(),
        icon: Inbox,
        badge: { count: pending, label: 'waiting for approval' },
    },
    { title: 'Leave Calendar', href: leaveCalendar(), icon: CalendarRange },
    { title: 'Leave Balances', href: leaveBalances(), icon: Scale },
];

const payrollNavItems: NavItem[] = [
    { title: 'Payroll Runs', href: payrollRuns(), icon: Wallet },
    { title: 'Allowances and Bonuses', href: payItems(), icon: ReceiptText },
    { title: 'Loans', href: loans(), icon: HandCoins },
    {
        title: 'Payroll Settings',
        href: payrollSettings(),
        icon: SlidersHorizontal,
    },
];

const companySetupNavItems: NavItem[] = [
    { title: 'Company Profile', href: companyProfile(), icon: Building2 },
    { title: 'Departments', href: departments(), icon: Network },
    { title: 'Positions', href: positions(), icon: BriefcaseBusiness },
    { title: 'Salary Grades', href: salaryGrades(), icon: Banknote },
    { title: 'Work Shifts', href: workShifts(), icon: Clock },
    { title: 'Holidays', href: holidays(), icon: CalendarDays },
    { title: 'Leave Types', href: leaveTypes(), icon: CalendarOff },
    { title: 'Payroll Schedule', href: payrollSchedule(), icon: CalendarClock },
    { title: 'Time Clock', href: timeClock(), icon: MapPin },
];

export function AppSidebar() {
    const { pendingLeave } = usePage().props;

    return (
        <Sidebar collapsible="icon">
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

            <SidebarContent className="gap-4 pt-2">
                <NavMain items={mainNavItems} />
                <NavMain label="Bank Record" items={bankRecordNavItems} />
                <NavMain label="Attendance" items={attendanceNavItems} />
                <NavMain label="Leave" items={leaveNavItems(pendingLeave)} />
                <NavMain label="Payroll" items={payrollNavItems} />
                <NavMain label="Company Setup" items={companySetupNavItems} />
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
