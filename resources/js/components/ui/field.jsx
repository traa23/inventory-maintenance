import * as React from "react";

export function Field({ label, error, hint, children, required }) {
    return (
        <div className="space-y-2">
            {label && (
                <label className="block text-sm font-medium leading-none text-foreground peer-disabled:cursor-not-allowed peer-disabled:opacity-70">
                    {label}
                    {required && (
                        <span className="ml-1 text-destructive">*</span>
                    )}
                </label>
            )}
            {children}
            {hint && <p className="text-xs text-muted-foreground">{hint}</p>}
            {error && (
                <p
                    role="alert"
                    className="text-xs font-medium text-destructive"
                >
                    {error}
                </p>
            )}
        </div>
    );
}
