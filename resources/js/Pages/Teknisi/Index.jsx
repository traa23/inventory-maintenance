import MasterPage from "../../components/MasterPage";
export default function TeknisiIndex({ teknisi, filters, canManage }) {
    return <MasterPage kind="teknisi" data={teknisi} filters={filters} canManage={canManage} />;
}
