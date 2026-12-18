import { spawnSync } from "node:child_process";

const isWin = process.platform === "win32";
const res = spawnSync(isWin ? "npx.cmd" : "npx", ["tsc", "--noEmit"], {
    encoding: "utf8",
    shell: isWin,
});

const output = `${res.stdout || ""}\n${res.stderr || ""}`;
const lines = output.split(/\r?\n/);

// Fatal runtime-breaking TypeScript diagnostics (missing imports, undefined identifiers, syntax errors)
const FATAL_CODES = /\berror TS(1\d{3}|2304|2305|2307|2552|2614)\b/;
const fatalErrors = lines.filter((line) => FATAL_CODES.test(line));

if (fatalErrors.length > 0) {
    console.error("\n❌ Fatal TypeScript symbol/import errors detected (would cause blank page in production):\n");
    for (const err of fatalErrors) {
        console.error("  " + err);
    }
    console.error(`\nFound ${fatalErrors.length} fatal error(s). Fix before deploying.\n`);
    process.exit(1);
}

console.log("✅ TypeScript symbol & import gate passed (0 undefined identifiers, 0 broken imports).");
