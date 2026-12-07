import { spawn, spawnSync } from "node:child_process";
import path from "node:path";
import { fileURLToPath } from "node:url";

const frontend = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "..");
const backend = path.resolve(frontend, "..");
const env = {
  ...process.env,
  APP_ENV: "testing",
  APP_DEBUG: "false",
  APP_URL: "http://127.0.0.1:8011",
  DB_CONNECTION: "sqlite",
  DB_DATABASE: path.join(frontend, ".runtime", "e2e.sqlite"),
  DB_URL: "",
  CACHE_STORE: "array",
  SESSION_DRIVER: "array",
  LOG_CHANNEL: "stderr",
  QUEUE_CONNECTION: "sync",
  MAIL_MAILER: "array",
  BCRYPT_ROUNDS: "4",
};
const prepare = spawnSync("php", [path.join(frontend, "tests", "prepare-api.php")], { env, cwd: backend, stdio: "inherit" });
if (prepare.status !== 0) process.exit(prepare.status ?? 1);
const server = spawn("php", ["-S", "127.0.0.1:8011", path.join(backend, "vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php")], { env, cwd: path.join(backend, "public"), stdio: "inherit" });
for (const signal of ["SIGINT", "SIGTERM"]) process.on(signal, () => server.kill());
server.on("exit", (code) => process.exit(code ?? 0));
