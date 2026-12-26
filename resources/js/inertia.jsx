import { createInertiaApp } from "@inertiajs/react";
import { createRoot } from "react-dom/client";
import { ConfirmDialog } from "@/components/shared/ConfirmDialog";
import { Notifications } from "@/components/shared/Notifications";

createInertiaApp({
    resolve: (name) => {
        const pages = import.meta.glob("./Pages/**/*.jsx", { eager: true });
        const page = pages[`./Pages/${name}.jsx`];

        if (!page) {
            throw new Error(`Halaman Inertia tidak ditemukan: ${name}`);
        }

        return page;
    },
    setup({ el, App, props }) {
        createRoot(el).render(
            <>
                <App {...props} />
                <Notifications initialFlash={props.initialPage.props.flash} />
                <ConfirmDialog />
            </>,
        );
    },
});
