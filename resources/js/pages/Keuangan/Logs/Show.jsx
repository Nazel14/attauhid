import KeuanganLayout from '@/Layouts/KeuanganLayout';
import LogShow from '@/Pages/Admin/Logs/Show';

// Detail log panel keuangan — lihat catatan di Keuangan/Logs/Index.jsx.
export default function Show(props) {
    return <LogShow {...props} Layout={KeuanganLayout} />;
}