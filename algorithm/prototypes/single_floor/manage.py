#!/usr/bin/env python3
"""
Smart Parking System - Cross-Platform Management CLI (manage.py)
Works natively on Windows (CMD / PowerShell / Git Bash), macOS, and Linux.
"""

import argparse
import os
import signal
import subprocess
import sys

from runtime_paths import PROTOTYPE_DIR as BASE_DIR, RUNTIME_DIR

IS_WINDOWS = sys.platform.startswith("win")

# PID & Log filenames
API_PID_FILE = RUNTIME_DIR / ".api.pid"
DASHBOARD_PID_FILE = RUNTIME_DIR / ".dashboard.pid"
API_LOG_FILE = RUNTIME_DIR / "api_server.log"
DASHBOARD_LOG_FILE = RUNTIME_DIR / "app_dashboard.log"

# Visual Formatting
def color(text, code):
    if sys.stdout.isatty():
        return f"\033[{code}m{text}\033[0m"
    return text

def cyan(t): return color(t, "36")
def green(t): return color(t, "32")
def yellow(t): return color(t, "33")
def red(t): return color(t, "31")
def bold(t): return color(t, "1")


def run_cmd(cmd, cwd=BASE_DIR, shell=True, check=False):
    """Utility to run system command across platforms."""
    try:
        return subprocess.run(cmd, cwd=cwd, shell=shell, check=check)
    except subprocess.CalledProcessError as e:
        print(red(f"Perintah gagal dengan exit code {e.returncode}: {cmd}"))
        return e


def get_python_exec():
    """Returns path to virtualenv python if present, else fallback to sys.executable."""
    venv_python = BASE_DIR / (".venv/Scripts/python.exe" if IS_WINDOWS else ".venv/bin/python")
    if venv_python.exists():
        return str(venv_python)
    return sys.executable


def ensure_requirements():
    """Ensure dependencies (including streamlit) are installed in the active environment."""
    py = get_python_exec()
    res = subprocess.run(f'"{py}" -c "import streamlit, psycopg, streamlit_autorefresh"', shell=True, capture_output=True)
    if res.returncode != 0:
        print(yellow("Dependensi belum terinstall di lingkungan Python."))
        print(cyan("Menginstall dependensi otomatis ke virtual environment (.venv)..."))
        cmd_venv()
        cmd_install_dev()


# -----------------------------------------------------------------------------
# COMMAND IMPLEMENTATIONS
# -----------------------------------------------------------------------------

def cmd_venv():
    print(cyan("Membuat virtual environment Python di .venv..."))
    run_cmd(f'"{sys.executable}" -m venv .venv')
    activate_cmd = ".venv\\Scripts\\activate" if IS_WINDOWS else "source .venv/bin/activate"
    print(green(f"Virtual environment berhasil dibuat. Aktifkan dengan: {activate_cmd}"))


def cmd_install():
    py = get_python_exec()
    print(cyan("Menginstall dependensi utama..."))
    run_cmd(f'"{py}" -m pip install -r requirements.txt')


def cmd_install_dev():
    cmd_install()
    py = get_python_exec()
    if (BASE_DIR / "requirements-dev.txt").exists():
        print(cyan("Menginstall dependensi dev & quality tools..."))
        run_cmd(f'"{py}" -m pip install -r requirements-dev.txt')


def cmd_run():
    ensure_requirements()
    print(cyan("Menjalankan pipeline utama Smart Parking..."))
    py = get_python_exec()
    run_cmd(f'"{py}" -m engine.workflow')


def cmd_api():
    ensure_requirements()
    print(cyan("Menjalankan REST API Server (http://127.0.0.1:8080)..."))
    py = get_python_exec()
    run_cmd(f'"{py}" -m interfaces.api_server')


def cmd_dashboard():
    ensure_requirements()
    print(cyan("Menjalankan Streamlit Dashboard..."))
    py = get_python_exec()
    run_cmd(f'"{py}" -m streamlit run interfaces/dashboard.py')


def cmd_simulator():
    ensure_requirements()
    print(cyan("Menjalankan Interactive CLI Simulator..."))
    py = get_python_exec()
    run_cmd(f'"{py}" -m interfaces.simulator')


def cmd_bootstrap():
    ensure_requirements()
    print(cyan("Menjalankan bootstrap database & validasi graph..."))
    py = get_python_exec()
    run_cmd(f'"{py}" -m tools.bootstrap_db')


def cmd_db_reset():
    ensure_requirements()
    print(yellow("Mereset database ke kondisi awal..."))
    py = get_python_exec()
    run_cmd(f'"{py}" -c "from engine.parking_state import reset_database; reset_database(); print(\'Database berhasil di-reset.\')"')


def cmd_db_up():
    print(cyan("Menyalakan kontainer PostgreSQL via Docker Compose..."))
    run_cmd("docker compose up -d")


def cmd_db_down():
    print(yellow("Mematikan kontainer PostgreSQL..."))
    run_cmd("docker compose down")


def cmd_db_logs():
    run_cmd("docker compose logs -f postgres")


def cmd_test():
    ensure_requirements()
    py = get_python_exec()
    print(cyan("Menjalankan Unit Tests (Graph Routing Audit)..."))
    unit_tests = run_cmd([py, "-m", "unittest", "discover", "-s", "tests"], shell=False)
    if unit_tests.returncode:
        raise SystemExit(unit_tests.returncode)
    print(cyan("Menjalankan Integration Scenario Tests..."))
    scenarios = run_cmd([py, "-m", "tests.test_scenarios"], shell=False)
    if scenarios.returncode:
        raise SystemExit(scenarios.returncode)


def cmd_lint():
    ensure_requirements()
    print(cyan("Memeriksa sintaks dan standar kode Python..."))
    py = get_python_exec()
    run_cmd(f'"{py}" -m compileall -q engine interfaces tools tests manage.py runtime_paths.py')
    run_cmd(f'"{py}" -m flake8 --max-line-length=100 --exclude=.venv,vendor .')


def cmd_format():
    ensure_requirements()
    py = get_python_exec()
    print(cyan("Merapikan format kode Python..."))
    run_cmd(f'"{py}" -m isort .')
    run_cmd(f'"{py}" -m black .')


def cmd_clean():
    print(yellow("Membersihkan bytecode Python dan cache temporer..."))
    py = get_python_exec()
    clean_script = (
        "import pathlib, shutil; "
        "[shutil.rmtree(p) for p in pathlib.Path('.').rglob('__pycache__')]; "
        "[p.unlink() for p in pathlib.Path('.').rglob('*.py[co]')]; "
        "[shutil.rmtree(p, ignore_errors=True) for p in ['.pytest_cache', '.coverage', '.mypy_cache'] if pathlib.Path(p).exists()]"
    )
    run_cmd(f'"{py}" -c "{clean_script}"')
    print(green("Pembersihan selesai."))


def is_process_running(pid):
    if not pid or pid <= 0:
        return False
    if IS_WINDOWS:
        try:
            out = subprocess.check_output(f'tasklist /FI "PID eq {pid}"', shell=True).decode()
            return str(pid) in out
        except Exception:
            return False
    else:
        try:
            os.kill(pid, 0)
            return True
        except OSError:
            return False


def kill_pid(pid):
    if not pid or pid <= 0:
        return
    if IS_WINDOWS:
        run_cmd(f"taskkill /F /PID {pid}", check=False)
    else:
        try:
            os.kill(pid, signal.SIGTERM)
        except OSError:
            pass


def start_background_process(command, pid_file, log_file):
    log_file.parent.mkdir(parents=True, exist_ok=True)
    if IS_WINDOWS:
        options = {
            "creationflags": subprocess.CREATE_NEW_PROCESS_GROUP | subprocess.DETACHED_PROCESS,
        }
    else:
        options = {"start_new_session": True}

    with log_file.open("a") as log_f:
        proc = subprocess.Popen(
            command,
            stdout=log_f,
            stderr=log_f,
            cwd=BASE_DIR,
            **options,
        )
    pid_file.write_text(str(proc.pid))
    return proc.pid


def cmd_start_all():
    cmd_db_up()
    cmd_bootstrap()
    ensure_requirements()
    
    py = get_python_exec()

    print(cyan("Menyalakan REST API Server di background..."))
    api_pid = int(API_PID_FILE.read_text().strip()) if API_PID_FILE.exists() else None
    if api_pid and is_process_running(api_pid):
        print(yellow("API Server sudah berjalan."))
    else:
        pid = start_background_process([py, "-m", "interfaces.api_server"], API_PID_FILE, API_LOG_FILE)
        print(green(f"API Server berhasil dinyalakan (PID: {pid}). Log: {API_LOG_FILE}"))

    print(cyan("Menyalakan Streamlit Dashboard di background..."))
    dash_pid = int(DASHBOARD_PID_FILE.read_text().strip()) if DASHBOARD_PID_FILE.exists() else None
    if dash_pid and is_process_running(dash_pid):
        print(yellow("Dashboard sudah berjalan."))
    else:
        pid = start_background_process(
            [py, "-m", "streamlit", "run", "interfaces/dashboard.py"],
            DASHBOARD_PID_FILE,
            DASHBOARD_LOG_FILE,
        )
        print(green(f"Dashboard berhasil dinyalakan (PID: {pid}). Log: {DASHBOARD_LOG_FILE}"))

    print("\n" + bold(green("======================================================================")))
    print(bold(green("  ✅ SELURUH SERVIS BERHASIL DINYALAKAN (DB + API + DASHBOARD)")))
    print(bold(green("======================================================================")))
    print(cyan("🌐 REST API Server  : http://localhost:8080"))
    print(cyan("📊 Streamlit UI     : http://localhost:8501"))
    print(yellow("Pantau status servis dengan : python manage.py status-all"))
    print(yellow("Matikan seluruh servis dengan: make stop-all (atau python manage.py stop-all)"))


def cmd_stop_all():
    print(yellow("Mematikan API Server..."))
    if API_PID_FILE.exists():
        try:
            kill_pid(int(API_PID_FILE.read_text().strip()))
        except Exception:
            pass
        API_PID_FILE.unlink(missing_ok=True)
    print(green("API Server dihentikan."))

    print(yellow("Mematikan Dashboard Streamlit..."))
    if DASHBOARD_PID_FILE.exists():
        try:
            kill_pid(int(DASHBOARD_PID_FILE.read_text().strip()))
        except Exception:
            pass
        DASHBOARD_PID_FILE.unlink(missing_ok=True)
    print(green("Dashboard dihentikan."))

    print(yellow("Mematikan Kontainer Database PostgreSQL..."))
    cmd_db_down()
    print(bold(red("🛑 SELURUH SERVIS BERHASIL DIHENTIKAN.")))


def cmd_status_all():
    print(bold(cyan("======================================================================")))
    print(bold(cyan("                  STATUS EKOSISTEM SMART PARKING                      ")))
    print(bold(cyan("======================================================================")))
    print(bold("1. PostgreSQL Database:"))
    run_cmd("docker compose ps")
    
    print("\n" + bold("2. REST API Server:"))
    api_pid = int(API_PID_FILE.read_text().strip()) if API_PID_FILE.exists() else None
    if api_pid and is_process_running(api_pid):
        print(green(f"🟢 Running (PID: {api_pid}) - http://localhost:8080"))
    else:
        print(red("🔴 Stopped"))

    print("\n" + bold("3. Streamlit Dashboard:"))
    dash_pid = int(DASHBOARD_PID_FILE.read_text().strip()) if DASHBOARD_PID_FILE.exists() else None
    if dash_pid and is_process_running(dash_pid):
        print(green(f"🟢 Running (PID: {dash_pid}) - http://localhost:8501"))
    else:
        print(red("🔴 Stopped"))
    print("")


# -----------------------------------------------------------------------------
# MAIN CLI DISPATCHER
# -----------------------------------------------------------------------------

COMMANDS = {
    "venv": cmd_venv,
    "install": cmd_install,
    "install-dev": cmd_install_dev,
    "run": cmd_run,
    "api": cmd_api,
    "dashboard": cmd_dashboard,
    "simulator": cmd_simulator,
    "bootstrap": cmd_bootstrap,
    "db-reset": cmd_db_reset,
    "db-up": cmd_db_up,
    "db-down": cmd_db_down,
    "db-logs": cmd_db_logs,
    "test": cmd_test,
    "lint": cmd_lint,
    "format": cmd_format,
    "clean": cmd_clean,
    "start-all": cmd_start_all,
    "stop-all": cmd_stop_all,
    "status-all": cmd_status_all,
}

def main():
    parser = argparse.ArgumentParser(
        description="Smart Parking System - Cross-Platform CLI Tool",
        usage="python manage.py <command>"
    )
    parser.add_argument("command", choices=list(COMMANDS.keys()), help="Nama perintah yang akan dijalankan")
    
    if len(sys.argv) < 2:
        print(bold(cyan("======================================================================")))
        print(bold(cyan("        SMART PARKING SYSTEM - CROSS-PLATFORM CLI (manage.py)         ")))
        print(bold(cyan("======================================================================")))
        print(yellow("Penggunaan:") + " python manage.py <command>\n")
        print(bold("Daftar Perintah yang Tersedia:"))
        for name in COMMANDS:
            print(f"  {green(name):<20}")
        print("\nContoh: python manage.py start-all")
        sys.exit(0)

    args = parser.parse_args()
    func = COMMANDS.get(args.command)
    if func:
        func()
    else:
        print(red(f"Perintah '{args.command}' tidak dikenal."))

if __name__ == "__main__":
    main()
