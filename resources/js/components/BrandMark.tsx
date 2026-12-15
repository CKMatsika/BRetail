import React from "react";

export function BrandMark({ size = 24 }: { size?: number }) {
    return (
        <svg
            xmlns="http://www.w3.org/2000/svg"
            viewBox="0 0 512 512"
            width={size}
            height={size}
            role="img"
            aria-label="Betterlink One"
            style={{ display: "block", flexShrink: 0, borderRadius: Math.round(size * 0.22) }}
        >
            <defs>
                <linearGradient id="bl-mark-bg" x1="0" y1="0" x2="1" y2="1">
                    <stop offset="0%" stopColor="#19735c" />
                    <stop offset="100%" stopColor="#0e4537" />
                </linearGradient>
                <linearGradient id="bl-mark-gold" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0%" stopColor="#f2c94c" />
                    <stop offset="100%" stopColor="#d49b1a" />
                </linearGradient>
            </defs>
            <rect width="512" height="512" rx="112" fill="url(#bl-mark-bg)" />
            <path d="M112 128v256" fill="none" stroke="#f6f8f7" strokeLinecap="round" strokeWidth="38" />
            <path d="M112 128h80c40 0 66 23 66 62s-26 64-66 64h-80" fill="none" stroke="#f6f8f7" strokeLinecap="round" strokeLinejoin="round" strokeWidth="38" />
            <path d="M112 254h90c42 0 70 25 70 65s-28 65-70 65h-90" fill="none" stroke="#f6f8f7" strokeLinecap="round" strokeLinejoin="round" strokeWidth="38" />
            <path d="M250 254h112" fill="none" stroke="url(#bl-mark-gold)" strokeLinecap="round" strokeWidth="26" />
            <path d="M318 164l48-36v256" fill="none" stroke="url(#bl-mark-gold)" strokeLinecap="round" strokeLinejoin="round" strokeWidth="38" />
            <path d="M322 384h88" fill="none" stroke="url(#bl-mark-gold)" strokeLinecap="round" strokeWidth="34" />
        </svg>
    );
}
