import React from "react";
import { Search } from "lucide-react";
import { Input } from "@/components/ui";

export function SearchBox({ value, onChange, placeholder = "Cari data..." }) {
    return (
        <div className="relative w-full sm:w-72">
            <Search
                className="absolute left-3 top-2.5 text-muted-foreground"
                size={16}
            />
            <Input
                value={value}
                onChange={(e) => onChange(e.target.value)}
                placeholder={placeholder}
                className="pl-9 h-9"
            />
        </div>
    );
}
