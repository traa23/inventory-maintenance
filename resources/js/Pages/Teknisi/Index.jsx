import { MasterPage } from "@/components/master/MasterPage";

export default function TeknisiIndex({ teknisi, filters, canManage }) {
    return <MasterPage kind="teknisi" data={teknisi} filters={filters} canManage={canManage} />;
}
