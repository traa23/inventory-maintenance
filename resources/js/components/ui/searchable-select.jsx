import * as React from "react";
import { Check, ChevronDown, Search, X } from "lucide-react";
import { cn } from "@/lib/utils";

export function SearchableSelect({
    value,
    onValueChange,
    placeholder = "Pilih opsi...",
    searchPlaceholder = "Cari...",
    emptyMessage = "Tidak ada hasil ditemukan.",
    options = [],
    disabled = false,
    className,
}) {
    const [open, setOpen] = React.useState(false);
    const [query, setQuery] = React.useState("");
    const containerRef = React.useRef(null);
    const inputRef = React.useRef(null);

    // Selected item
    const selectedOption = React.useMemo(() => {
        if (!value) return null;
        return options.find((opt) => String(opt.value) === String(value)) || null;
    }, [value, options]);

    // Filtered options based on search query
    const filteredOptions = React.useMemo(() => {
        if (!query.trim()) return options;
        const q = query.toLowerCase();
        return options.filter(
            (opt) =>
                (opt.label && opt.label.toLowerCase().includes(q)) ||
                (opt.sublabel && opt.sublabel.toLowerCase().includes(q)) ||
                (opt.kode && opt.kode.toLowerCase().includes(q))
        );
    }, [options, query]);

    // Handle outside click to close
    React.useEffect(() => {
        function handleClickOutside(event) {
            if (
                containerRef.current &&
                !containerRef.current.contains(event.target)
            ) {
                setOpen(false);
            }
        }

        if (open) {
            document.addEventListener("mousedown", handleClickOutside);
            // Focus search input when opening
            setTimeout(() => inputRef.current?.focus(), 50);
        }

        return () => {
            document.removeEventListener("mousedown", handleClickOutside);
        };
    }, [open]);

    // Handle ESC key
    React.useEffect(() => {
        function handleKeyDown(e) {
            if (e.key === "Escape" && open) {
                setOpen(false);
            }
        }
        window.addEventListener("keydown", handleKeyDown);
        return () => window.removeEventListener("keydown", handleKeyDown);
    }, [open]);

    return (
        <div ref={containerRef} className={cn("relative w-full", className)}>
            {/* Trigger Button */}
            <button
                type="button"
                disabled={disabled}
                onClick={() => setOpen((prev) => !prev)}
                className={cn(
                    "flex h-9 w-full items-center justify-between rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs transition-colors",
                    "focus:outline-hidden focus:ring-1 focus:ring-ring disabled:cursor-not-allowed disabled:opacity-50",
                    "hover:bg-accent/40 text-left",
                    !selectedOption && "text-muted-foreground"
                )}
                aria-expanded={open}
            >
                <span className="truncate pr-2">
                    {selectedOption ? selectedOption.label : placeholder}
                </span>
                <ChevronDown className="size-4 shrink-0 opacity-50 transition-transform duration-200" />
            </button>

            {/* Dropdown Menu */}
            {open && (
                <div className="absolute left-0 top-full z-50 mt-1 max-h-72 w-full min-w-[280px] overflow-hidden rounded-md border border-border bg-popover text-popover-foreground shadow-lg animate-in fade-in-0 zoom-in-95">
                    {/* Search Input Box */}
                    <div className="flex items-center border-b border-border px-3 py-2 bg-muted/20">
                        <Search className="mr-2 size-4 shrink-0 opacity-50" />
                        <input
                            ref={inputRef}
                            value={query}
                            onChange={(e) => setQuery(e.target.value)}
                            placeholder={searchPlaceholder}
                            className="flex h-8 w-full rounded-md bg-transparent text-sm outline-hidden placeholder:text-muted-foreground"
                        />
                        {query && (
                            <button
                                type="button"
                                onClick={() => setQuery("")}
                                className="p-1 hover:text-foreground text-muted-foreground"
                            >
                                <X className="size-3.5" />
                            </button>
                        )}
                    </div>

                    {/* Options List */}
                    <div className="max-h-56 overflow-y-auto p-1">
                        {filteredOptions.length === 0 ? (
                            <div className="py-6 text-center text-xs text-muted-foreground">
                                {emptyMessage}
                            </div>
                        ) : (
                            filteredOptions.map((opt) => {
                                const isSelected =
                                    String(opt.value) === String(value);
                                return (
                                    <div
                                        key={String(opt.value)}
                                        onClick={() => {
                                            onValueChange(opt.value);
                                            setOpen(false);
                                            setQuery("");
                                        }}
                                        className={cn(
                                            "relative flex cursor-pointer select-none items-center rounded-sm px-2.5 py-2 text-sm outline-hidden transition-colors",
                                            "hover:bg-accent hover:text-accent-foreground",
                                            isSelected && "bg-accent/70 font-medium"
                                        )}
                                    >
                                        <div className="flex-1 truncate">
                                            <div className="flex items-center justify-between">
                                                <span className="truncate text-foreground font-medium">
                                                    {opt.nama || opt.label}
                                                </span>
                                                {opt.badge && (
                                                    <span className="ml-2 inline-flex items-center rounded px-1.5 py-0.5 text-[10px] font-semibold bg-primary/10 text-primary">
                                                        {opt.badge}
                                                    </span>
                                                )}
                                            </div>
                                            {opt.sublabel && (
                                                <p className="truncate text-xs text-muted-foreground mt-0.5">
                                                    {opt.sublabel}
                                                </p>
                                            )}
                                        </div>
                                        {isSelected && (
                                            <Check className="ml-2 size-4 shrink-0 text-primary" />
                                        )}
                                    </div>
                                );
                            })
                        )}
                    </div>
                </div>
            )}
        </div>
    );
}
