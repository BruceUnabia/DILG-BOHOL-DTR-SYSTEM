import { Briefcase, ClipboardPen, FileText, History, House } from '@lucide/vue';
import { dashboard } from '@/routes';
import { dailyTimeRecord, history } from '@/routes/attendance';
import { index as corrections } from '@/routes/corrections';
import { index as outsideWork } from '@/routes/outside-work';

export const employeeTabs = [
    { title: 'Home', href: dashboard(), icon: House },
    { title: 'History', href: history(), icon: History },
    { title: 'DTR', href: dailyTimeRecord(), icon: FileText },
    { title: 'Official Business', href: outsideWork(), icon: Briefcase },
    { title: 'Corrections', href: corrections(), icon: ClipboardPen },
];
