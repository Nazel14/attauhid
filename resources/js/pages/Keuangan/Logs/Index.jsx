import KeuanganLayout from '@/Layouts/KeuanganLayout';
import LogIndex from '@/Pages/Admin/Logs/Index';

// Halaman log panel keuangan: tampilan sama dengan panel tahfizh,
// hanya layout-nya KeuanganLayout. Data & route datang dari
// Keuangan\LogAktivitasController.
export default function Index(props) {
    return <LogIndex {...props} Layout={KeuanganLayout} />;
}