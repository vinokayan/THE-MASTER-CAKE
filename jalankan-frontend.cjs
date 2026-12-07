const fs = require("node:fs");
const path = require("node:path");
const { spawnSync } = require("node:child_process");

const project = path.resolve(process.argv[2] || process.cwd());
const frontendPort = Number(process.env.THE_MASTER_FRONTEND_PORT || "3000");
const laravelPort = Number(process.env.THE_MASTER_LARAVEL_PORT || "8000");
const sources = path.join(project, "src");
const runtime = path.join(project, ".runtime", "the-master-next-work");
const marker = path.join(runtime, ".the-master-frontend");
const defaults = path.join(__dirname, "NextConfig");

function run(command, args, options) {
    const result = spawnSync(command, args, { stdio: "inherit", ...options });
    if (result.error) throw result.error;
    return result.status ?? 1;
}

function validPort(port) {
    return Number.isInteger(port) && port > 0 && port <= 65535;
}

function repairCatalog() {
    const relative = path.join("resources", "views", "storefront", "catalog.blade.php");
    const file = path.join(project, relative);
    if (!fs.existsSync(file)) return;

    const source = fs.readFileSync(file, "utf8");
    const typo = "new AppHttpResourcesProductImageResource(";
    if (!source.includes(typo)) return;

    const backup = path.join(runtime, "catalog.blade.php.original");
    if (!fs.existsSync(backup)) fs.copyFileSync(file, backup, fs.constants.COPYFILE_EXCL);
    fs.writeFileSync(file, source.replaceAll(typo, "new \\App\\Http\\Resources\\ProductImageResource("));
    console.log("Referensi kelas foto produk diperbaiki.");
    const reset = run("php", ["artisan", "view:clear"], { cwd: project });
    if (reset !== 0) console.error("Laravel belum berhasil membersihkan cache tampilan.");
}

function main() {
    if (!fs.existsSync(path.join(project, "artisan")) || !fs.existsSync(path.join(sources, "app"))) {
        throw new Error("Pilih folder utama yang berisi artisan dan src/app.");
    }
    if (!validPort(frontendPort) || !validPort(laravelPort) || frontendPort === laravelPort) {
        throw new Error("Port Laravel dan frontend harus valid dan berbeda.");
    }
    if (Number(process.versions.node.split(".")[0]) < 22) {
        throw new Error("Frontend ini memerlukan Node.js 22 atau lebih baru.");
    }

    if (!fs.existsSync(runtime)) {
        fs.mkdirSync(runtime, { recursive: true });
        fs.writeFileSync(marker, "Folder kerja frontend lokal The Master\n", { flag: "wx" });
    } else if (!fs.existsSync(marker)) {
        throw new Error("Folder kerja frontend sudah ada tanpa penanda. Ganti nama folder itu sebelum mencoba kembali.");
    }

    repairCatalog();
    const stagedSources = path.join(runtime, "src");
    fs.rmSync(stagedSources, { recursive: true, force: true });
    fs.cpSync(sources, stagedSources, { recursive: true });

    for (const filename of ["next.config.ts", "postcss.config.mjs", "tsconfig.json"]) {
        const original = path.join(project, filename);
        fs.copyFileSync(fs.existsSync(original) ? original : path.join(defaults, filename), path.join(runtime, filename));
    }

    const lock = "package-lock.json";
    const bundledLock = fs.readFileSync(path.join(defaults, lock));
    const runtimeLock = path.join(runtime, lock);
    const lockChanged = !fs.existsSync(runtimeLock) || !bundledLock.equals(fs.readFileSync(runtimeLock));
    const installedMarker = path.join(runtime, ".npm-ci-complete");
    fs.copyFileSync(path.join(defaults, "package.json"), path.join(runtime, "package.json"));
    fs.writeFileSync(runtimeLock, bundledLock);
    const next = path.join(runtime, "node_modules", "next", "dist", "bin", "next");

    if (lockChanged || !fs.existsSync(next) || !fs.existsSync(installedMarker)) {
        fs.rmSync(installedMarker, { force: true });
        const args = ["ci", "--no-audit", "--no-fund"];
        const install = process.platform === "win32"
            ? run("cmd.exe", ["/d", "/c", "npm.cmd", ...args], { cwd: runtime })
            : run("npm", args, { cwd: runtime });
        if (install !== 0) throw new Error("Pemasangan dependensi Next.js gagal. Lihat pesan npm di atas.");
        fs.writeFileSync(installedMarker, "npm ci selesai\n");
    }

    const frontendUrl = "http://localhost:" + frontendPort;
    const laravelUrl = "http://127.0.0.1:" + laravelPort;
    console.log("Frontend: " + frontendUrl);
    console.log("API Laravel: " + laravelUrl);
    return run(process.execPath, [next, "dev", "--hostname", "localhost", "--port", String(frontendPort)], {
        cwd: runtime,
        env: {
            ...process.env,
            NEXT_TELEMETRY_DISABLED: "1",
            LARAVEL_API_URL: laravelUrl + "/api/v1",
            MEDIA_ORIGINS: laravelUrl + ",http://localhost:" + laravelPort,
            APP_ORIGIN: frontendUrl,
            ALLOW_LOCAL_MEDIA: "true",
        },
    });
}

try {
    process.exitCode = main();
} catch (error) {
    console.error(error.message);
    process.exitCode = 1;
}
