import { useEffect } from "react";
import { useForm } from "@inertiajs/react";
import { config } from "./config";

/** Isi, pengiriman, dan pesan error form tambah / ubah data master. */
export function useMasterForm({ kind, item, open, onOpenChange }) {
    const cfg = config[kind];
    const { data, setData, post, put, transform, processing, errors, reset, clearErrors } =
        useForm(cfg.defaults);

    useEffect(() => {
        if (open) {
            clearErrors();
            setData(
                item
                    ? Object.fromEntries(
                          Object.keys(cfg.defaults).map((key) => [
                              key,
                              item[key] ?? cfg.defaults[key],
                          ]),
                      )
                    : { ...cfg.defaults },
            );
        } else {
            reset();
        }
    }, [item, open]);

    const submit = (e) => {
        e.preventDefault();
        const options = {
            onSuccess: () => onOpenChange(false),
            preserveScroll: true,
        };

        if (item) {
            // Stok hanya diubah lewat Penyesuaian Stok agar perubahannya tercatat.
            transform(({ stok_ready, ...rest }) => rest);
            put(`${cfg.endpoint}/${item.id}`, options);
        } else {
            transform((values) => values);
            post(cfg.endpoint, options);
        }
    };

    return { cfg, data, setData, processing, errors, submit };
}
