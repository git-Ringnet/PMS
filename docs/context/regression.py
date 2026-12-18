"""Run Checkout checks in a clean subprocess environment and a disposable Laravel root."""
from base64 import b64encode
import os
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile
import xml.etree.ElementTree as ET


ROOT = Path(__file__).resolve().parents[2]
BE = ROOT / "backend"
FE = ROOT / "frontend"
FEATURES = ("CheckoutBusinessRulesTest", "CheckoutRestoreTest",
            "ActivityLogPrefixTest", "Row470DayUseCheckoutAvailabilityTest")
TASK = "FO-CHK-BULK"


class Blocked(Exception):
    pass


def clean_env():
    # Do not forward DB, service credentials, PHP/Node options, or dotenv settings.
    return {key: os.environ[key] for key in ("PATH", "SystemRoot", "WINDIR", "TEMP", "TMP", "TMPDIR")
            if key in os.environ}


def run(cmd, cwd, env, timeout=240):
    return subprocess.run(cmd, cwd=cwd, env=env, encoding="utf-8", errors="replace",
                          stdout=subprocess.PIPE, stderr=subprocess.STDOUT, timeout=timeout)


def frontend():
    files = sorted((FE / "tests").glob("checkout-*.test.js"))
    required = {"checkout-status.test.js", "checkout-single-guest-547.test.js",
                "checkout-realtime-tabs.test.js"}
    if not required.issubset({f.name for f in files}):
        raise Blocked("Thiếu test Checkout frontend.")
    behavior = ROOT / "docs/context/tests/checkout-bulk.test.mjs"
    result = run(["node", "--test", "--test-reporter=tap", *files, behavior], FE, clean_env())
    summary = [line for line in result.stdout.splitlines() if line.startswith("# ")]
    for line in result.stdout.splitlines():
        if line.startswith(("not ok ", "  location:", "  error:", "  failureType:")):
            print(line[:350])
    print("\n".join(summary[-8:]))
    if result.returncode:
        return False
    if "# skipped 0" not in summary or "# todo 0" not in summary or "# pass 0" in summary:
        raise Blocked("Bộ test frontend thiếu kết quả hoặc có ca bị bỏ qua.")
    return True


# The guard runs on each Laravel bootstrap, before providers or RefreshDatabase.
# Only SQLite is registered. Branch headers and shared models use the same in-memory DB.
BOOTSTRAP = r"""<?php
$app = require __DIR__.'/init.php';
$app->afterBootstrapping(Illuminate\Foundation\Bootstrap\LoadConfiguration::class, function ($app) {
    $config = $app['config'];
    $db = $config['database.connections.sqlite'];
    if (PDO::getAvailableDrivers() !== ['sqlite'] || realpath($app->basePath()) !== realpath(getcwd())
        || !$app->environment('testing') || $config['database.default'] !== 'sqlite'
        || $config['database_domains.system_connection'] !== 'sqlite'
        || $db['driver'] !== 'sqlite' || $db['database'] !== ':memory:' || !empty($db['url'])) {
        throw new RuntimeException('PMS_DB_GUARD');
    }
    $config['database.connections'] = ['sqlite' => $db];
    $config['database_domains.branch_connections'] =
        array_fill_keys(array_keys($config['database_domains.branch_connections']), 'sqlite');
});
return $app;
"""


def prepare_backend(folder):
    for directory in ("bootstrap/cache", "storage/framework/views", "storage/logs"):
        (folder / directory).mkdir(parents=True)
    # No .env, storage, DB files, cached config or local test overrides.
    for name in ("composer.json", "bootstrap/providers.php"):
        shutil.copyfile(BE / name, folder / name)
    shutil.copyfile(BE / "bootstrap/app.php", folder / "bootstrap/init.php")
    (folder / "bootstrap/app.php").write_text(BOOTSTRAP, encoding="utf-8")
    for directory in ("config", "routes", "database/migrations", "database/report_templates",
                      "database/data/i18n"):
        for src in (BE / directory).rglob("*"):
            if src.suffix not in {".php", ".json", ".html"} or not src.is_file():
                continue
            if not src.resolve().is_relative_to((BE / directory).resolve()) or src.is_symlink():
                raise Blocked(f"Nguồn liên kết ngoài thư mục kiểm thử: {src.name}")
            dst = folder / src.relative_to(BE)
            dst.parent.mkdir(parents=True, exist_ok=True)
            shutil.copyfile(src, dst)
    env = clean_env()
    env.update(APP_ENV="testing", APP_BASE_PATH=str(folder), COMPOSER_VENDOR_DIR=str(BE / "vendor"),
               APP_KEY="base64:" + b64encode(os.urandom(32)).decode("ascii"), BCRYPT_ROUNDS="4",
               DB_CONNECTION="sqlite", DB_DATABASE=":memory:", SYSTEM_DB_CONNECTION="sqlite",
               CACHE_STORE="array", SESSION_DRIVER="array", QUEUE_CONNECTION="sync",
               MAIL_MAILER="array", BROADCAST_CONNECTION="null", LOG_CHANNEL="null")
    return env


def php_command(folder, env):
    php = shutil.which("php")
    if not php:
        raise Blocked("Thiếu PHP CLI.")
    cmd = [php, "-n", "-d", "allow_url_fopen=0", "-d", "memory_limit=512M"]
    if os.name == "nt":
        cmd += ["-d", "extension_dir=" + str(Path(php).parent / "ext")]
    compiled = run([*cmd, "-m"], folder, env).stdout.lower().splitlines()
    for module in ("ctype", "dom", "fileinfo", "iconv", "mbstring", "openssl", "pdo", "pdo_sqlite",
                   "simplexml", "tokenizer", "xml", "xmlreader", "xmlwriter"):
        if module not in compiled:
            cmd += ["-d", "extension=" + module]
    allowed = (folder, BE / "vendor", BE / "app", BE / "tests", BE / "database/factories", BE / "database/seeders")
    cmd += ["-d", 'open_basedir="' + os.pathsep.join(map(str, allowed)) + '"']
    check = run([*cmd, "-r", "echo implode(',', PDO::getAvailableDrivers());"], folder, env)
    if check.returncode or check.stdout.strip() != "sqlite":
        raise Blocked("Không xác minh được PHP chỉ có PDO SQLite. " + check.stdout[:500])
    return cmd


def backend():
    phpunit = BE / "vendor/phpunit/phpunit/phpunit"
    files = [BE / f"tests/Feature/{name}.php" for name in FEATURES]
    if not all(path.is_file() for path in [phpunit, BE / "vendor/autoload.php", *files]):
        raise Blocked("Thiếu PHPUnit, Composer vendor hoặc file test Checkout.")
    with tempfile.TemporaryDirectory(prefix="pms-checkout-") as temp:
        folder = Path(temp).resolve()
        env = prepare_backend(folder)
        php = php_command(folder, env)
        report = folder / "results.xml"
        result = run([*php, phpunit, "--no-configuration", "--do-not-cache-result", "--no-progress",
                      "--fail-on-empty-test-suite", "--log-junit", report, *files], folder, env)
        print(result.stdout[:3000].strip())
        if "PMS_DB_GUARD" in result.stdout or not report.exists():
            raise Blocked("Không xác minh được môi trường hoặc báo cáo PHPUnit.")
        if result.returncode:
            return False
        tests = ET.parse(report).findall(".//testcase")
        classes = {test.get("class", "").split("\\")[-1] for test in tests}
        if not set(FEATURES).issubset(classes) or any(test.find("skipped") is not None for test in tests):
            raise Blocked("Thiếu kết quả hoặc có ca PHPUnit bị bỏ qua.")
        print(f"{len(tests)} ca, SQLite :memory: cho nghiệp vụ và hệ thống.")
        return True


def main(args):
    if args != [TASK]:
        print(f"Bị chặn | Dùng: python -I -B -X utf8 docs/context/regression.py {TASK}")
        return 2
    status = 0
    for name, check in (("Frontend", frontend), ("Backend", backend)):
        try:
            passed = check()
            print(f"{name} | {'Đạt' if passed else 'Lỗi'}", flush=True)
            if not passed:
                status = 1
        except (Blocked, OSError, subprocess.TimeoutExpired, ET.ParseError) as exc:
            print(f"{name} | Bị chặn | {exc}", flush=True)
            status = status or 2
    return status


if __name__ == "__main__":
    sys.stdout.reconfigure(encoding="utf-8")
    sys.exit(main(sys.argv[1:]))
