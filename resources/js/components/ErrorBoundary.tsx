import React from "react";

type Props = {
    children: React.ReactNode;
    scope?: "app" | "module";
    moduleName?: string;
    resetKey?: string | number;
};

type State = {
    hasError: boolean;
    errorMessage: string;
};

export default class ErrorBoundary extends React.Component<Props, State> {
    constructor(props: Props) {
        super(props);
        this.state = { hasError: false, errorMessage: "" };
    }

    static getDerivedStateFromError(error: unknown): State {
        const msg =
            error instanceof Error
                ? error.message
                : typeof error === "string"
                  ? error
                  : "An unexpected rendering error occurred.";
        return { hasError: true, errorMessage: msg };
    }

    componentDidCatch(error: unknown, info: React.ErrorInfo): void {
        console.error("[Betterlink One ErrorBoundary]", error, info.componentStack);
    }

    componentDidUpdate(prevProps: Props): void {
        if (this.state.hasError && prevProps.resetKey !== this.props.resetKey) {
            this.setState({ hasError: false, errorMessage: "" });
        }
    }

    render() {
        if (!this.state.hasError) {
            return this.props.children;
        }

        const isModule = this.props.scope === "module";

        return (
            <div
                role="alert"
                style={{
                    maxWidth: isModule ? 640 : 520,
                    margin: isModule ? "24px auto" : "80px auto",
                    padding: "24px 28px",
                    background: "#ffffff",
                    border: "1px solid #fecaca",
                    borderLeft: "4px solid #dc2626",
                    borderRadius: 12,
                    boxShadow: "0 10px 28px rgba(15, 23, 42, 0.08)",
                    fontFamily: "system-ui, -apple-system, sans-serif",
                    color: "#0f172a",
                }}
            >
                <div style={{ fontSize: 12, fontWeight: 700, textTransform: "uppercase", letterSpacing: "0.05em", color: "#b91c1c" }}>
                    Betterlink One · Safe Recovery Mode
                </div>
                <h3 style={{ margin: "6px 0 8px", fontSize: 18 }}>
                    {isModule
                        ? `The ${this.props.moduleName || "active"} module encountered a display issue`
                        : "This page encountered a display issue"}
                </h3>
                <p style={{ margin: "0 0 14px", fontSize: 13.5, color: "#475569", lineHeight: 1.5 }}>
                    Your business data is completely safe and unaffected.{" "}
                    {isModule
                        ? "All other modules in the sidebar continue working normally."
                        : "Click Reload below to refresh your session."}
                </p>
                {this.state.errorMessage && (
                    <pre
                        style={{
                            margin: "0 0 16px",
                            padding: "8px 10px",
                            borderRadius: 8,
                            background: "#f8fafc",
                            border: "1px solid #e2e8f0",
                            fontSize: 11.5,
                            color: "#64748b",
                            whiteSpace: "pre-wrap",
                            wordBreak: "break-word",
                        }}
                    >
                        {this.state.errorMessage}
                    </pre>
                )}
                <div style={{ display: "flex", gap: 10, flexWrap: "wrap" }}>
                    <button
                        type="button"
                        onClick={() => this.setState({ hasError: false, errorMessage: "" })}
                        style={{
                            padding: "8px 14px",
                            borderRadius: 8,
                            border: 0,
                            background: "#0d5c46",
                            color: "#ffffff",
                            fontWeight: 600,
                            fontSize: 13,
                            cursor: "pointer",
                        }}
                    >
                        Try Again
                    </button>
                    <button
                        type="button"
                        onClick={() => window.location.reload()}
                        style={{
                            padding: "8px 14px",
                            borderRadius: 8,
                            border: "1px solid #cbd5e1",
                            background: "#ffffff",
                            color: "#0f172a",
                            fontWeight: 600,
                            fontSize: 13,
                            cursor: "pointer",
                        }}
                    >
                        Reload Page
                    </button>
                    <a
                        href="/dashboard"
                        style={{
                            padding: "8px 14px",
                            borderRadius: 8,
                            border: "1px solid #cbd5e1",
                            background: "#f8fafc",
                            color: "#0f172a",
                            fontWeight: 600,
                            fontSize: 13,
                            textDecoration: "none",
                        }}
                    >
                        Back to Overview
                    </a>
                </div>
            </div>
        );
    }
}
