import { usePage } from "@inertiajs/react";

/** Admin dan Supervisor: ubah data master, koreksi stok, pembatalan, dan ekspor. */
export const useCanManageInventory = () =>
    Boolean(usePage().props.auth?.can_manage_inventory);
