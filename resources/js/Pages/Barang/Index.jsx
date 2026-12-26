import { MasterPage } from "@/components/master/MasterPage";

export default function BarangIndex({ barang, filters, canManage }) {
    return <MasterPage kind="barang" data={barang} filters={filters} canManage={canManage} />;
}
