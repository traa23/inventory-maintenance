import React from "react";
import { router } from "@inertiajs/react";
import { Button } from "@/components/ui";

export function Pagination({ data }) {
    if (!data?.links || data.links.length <= 3) return null;

    return (
        <div className="flex flex-wrap items-center justify-end gap-1.5 border-t border-border px-6 py-4">
            {data.links.map((link, index) => (
                <Button
                    key={index}
                    variant={link.active ? "default" : "outline"}
                    size="sm"
                    disabled={!link.url}
                    onClick={() =>
                        router.visit(link.url, {
                            preserveState: true,
                            preserveScroll: true,
                        })
                    }
                >
                    <span dangerouslySetInnerHTML={{ __html: link.label }} />
                </Button>
            ))}
        </div>
    );
}
