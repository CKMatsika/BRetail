import React, { useEffect } from "react";
import { X } from "lucide-react";

type TradeDrawerProps = {
    open: boolean;
    title: string;
    subtitle?: string;
    onClose: () => void;
    wide?: boolean;
    children: React.ReactNode;
};

export function TradeDrawer({
    open,
    title,
    subtitle,
    onClose,
    wide = false,
    children,
}: TradeDrawerProps) {
    useEffect(() => {
        if (!open) return;
        const onKey = (e: KeyboardEvent) => {
            if (e.key === "Escape") onClose();
        };
        window.addEventListener("keydown", onKey);
        return () => window.removeEventListener("keydown", onKey);
    }, [open, onClose]);

    if (!open) return null;

    return (
        <div
            className="trade-drawer-backdrop"
            role="dialog"
            aria-modal="true"
            aria-label={title}
            onClick={(e) => {
                if (e.target === e.currentTarget) onClose();
            }}
        >
            <div
                className={`trade-drawer-panel${wide ? " trade-drawer-panel--wide" : ""}`}
            >
                <div className="trade-drawer-header">
                    <div>
                        <h3>{title}</h3>
                        {subtitle && <p>{subtitle}</p>}
                    </div>
                    <button
                        type="button"
                        className="trade-drawer-close"
                        onClick={onClose}
                        aria-label="Close panel"
                        title="Close (Esc)"
                    >
                        <X size={18} />
                    </button>
                </div>
                <div className="trade-drawer-body">{children}</div>
            </div>
        </div>
    );
}
