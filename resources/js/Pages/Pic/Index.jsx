import MasterPage from "../../components/MasterPage";
export default function PicIndex({ pic, filters, canManage }) {
    return <MasterPage kind="pic" data={pic} filters={filters} canManage={canManage} />;
}
