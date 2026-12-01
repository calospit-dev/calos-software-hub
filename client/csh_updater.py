"""
======================================================================
Calos Software Hub — Modulo Universale di Auto-Aggiornamento, Licenza & Kill-Switch
Autore: Calogero Pitrone (Calos) — https://www.calospit.com/
======================================================================
CARATTERISTICHE PRINCIPALI:
1. Kill-Switch Selettivo per Singolo PC: Calos può disattivare da remoto
   uno specifico computer (es. PC di casa non autorizzato) mantenendo
   attivi i computer della reception o della segreteria.
2. Kill-Switch Globale di Licenza: disattivazione completa dell'azienda.
3. Gatekeeper Pagamenti: notifica gli aggiornamenti ma sblocca il download
   solo ad autorizzazione avvenuta.
4. Zero Dipendenze Esterne (standard library Python).
5. Verifica Crittografica SHA-256 e salvaguardia database locali (.db, .csv, .xlsx).
======================================================================
"""

import os
import sys
import json
import uuid
import getpass
import hashlib
import platform
import tempfile
import zipfile
import subprocess
import urllib.request
import urllib.parse
import urllib.error
from typing import Optional, Callable, Dict, Any, List

DEFAULT_HUB_URL = os.getenv("CSH_HUB_URL", "http://localhost/hub")
SUPPORT_CONTACT = os.getenv("CSH_SUPPORT_CONTACT", "support@example.com")


def get_hardware_fingerprint() -> str:
    """Genera un'impronta hardware univoca e anonima del PC."""
    try:
        mac = str(uuid.getnode())
    except Exception:
        mac = "0"
    raw = f"{platform.node()}#{platform.machine()}#{platform.processor()}#{mac}"
    return hashlib.sha256(raw.encode('utf-8')).hexdigest()[:24]


class CSHUpdater:
    def __init__(
        self, 
        app_key: str, 
        current_version: str, 
        license_key: Optional[str] = None,
        client_name: Optional[str] = None,
        hub_url: str = DEFAULT_HUB_URL
    ):
        self.app_key = app_key.strip().lower()
        self.current_version = current_version.strip()
        self.license_key = license_key.strip() if license_key else self._load_or_create_local_license()
        self.client_name = client_name or f"{platform.node()} (Client)"
        self.hub_url = hub_url.rstrip('/')
        
        # Identità della macchina per Kill-Switch selettivo
        self.machine_id = get_hardware_fingerprint()
        self.pc_name = platform.node()
        self.os_user = getpass.getuser()
        self.os_info = f"{platform.system()} {platform.release()} ({platform.machine()})"

    def _load_or_create_local_license(self) -> str:
        """Legge o crea un identificativo licenza locale."""
        base_dir = os.path.dirname(os.path.abspath(sys.argv[0]))
        lic_file = os.path.join(base_dir, "license.key")
        if os.path.isfile(lic_file):
            try:
                with open(lic_file, 'r', encoding='utf-8') as f:
                    content = f.read().strip()
                    if content:
                        return content
            except Exception:
                pass
        return f"MID-{get_hardware_fingerprint()[:10].upper()}"

    def check_license_and_updates(self, timeout: int = 6) -> Dict[str, Any]:
        """Interroga l'Hub inviando le credenziali di licenza e l'identità del PC."""
        params = {
            "app": self.app_key,
            "current_version": self.current_version,
            "license_key": self.license_key,
            "machine_id": self.machine_id,
            "pc_name": self.pc_name,
            "os_user": self.os_user,
            "os_info": self.os_info,
            "client_name": self.client_name
        }
        endpoint = f"{self.hub_url}/api/v1/check.php?{urllib.parse.urlencode(params)}"

        req = urllib.request.Request(
            endpoint,
            headers={"User-Agent": f"CSH-Client/{self.app_key} (v{self.current_version}; PC:{self.pc_name})"}
        )

        try:
            with urllib.request.urlopen(req, timeout=timeout) as response:
                if response.status == 200:
                    data = json.loads(response.read().decode('utf-8'))
                    return data
        except Exception as e:
            return {
                "status": "offline",
                "kill_switch": False,
                "has_update": False,
                "message": f"Hub non raggiungibile: {str(e)}"
            }

        return {"status": "error", "kill_switch": False, "has_update": False}

    def verify_and_enforce_kill_switch(self, check_result: Dict[str, Any]):
        """Se il Kill-Switch (globale o per singolo PC) è attivo, blocca l'accesso ed esce."""
        if check_result.get("kill_switch") is True:
            title = check_result.get("block_title", "⛔ ACCESSO PROGRAMMA SOSPESO")
            msg = check_result.get("block_message", "Postazione non autorizzata o licenza sospesa. Contattare Calogero Pitrone.")
            scope = check_result.get("scope", "device")
            scope_info = f"Ambito blocco: {'Singolo PC (' + self.pc_name + ')' if scope == 'device' else 'Licenza Aziendale'}"

            print(f"\n{'=' * 65}\n{title}\n{msg}\n{scope_info}\n{'=' * 65}\n")

            try:
                import tkinter as tk
                from tkinter import messagebox
                root = tk.Tk()
                root.withdraw()
                messagebox.showerror(
                    title, 
                    f"{title}\n\n{msg}\n\nPostazione: {self.pc_name} (Utente: {self.os_user})\n\nContattare: {SUPPORT_CONTACT}"
                )
                root.destroy()
            except Exception:
                pass

            sys.exit(1)

    def download_package(
        self, 
        download_url: str, 
        expected_sha256: Optional[str] = None, 
        progress_callback: Optional[Callable[[int, int], None]] = None
    ) -> str:
        temp_dir = tempfile.gettempdir()
        temp_file_path = os.path.join(temp_dir, f"csh_update_{self.app_key}.zip")

        req = urllib.request.Request(
            download_url,
            headers={"User-Agent": f"CSH-Client/{self.app_key} (v{self.current_version})"}
        )

        hasher = hashlib.sha256()

        with urllib.request.urlopen(req, timeout=60) as response, open(temp_file_path, 'wb') as out_file:
            total_size = int(response.headers.get('Content-Length', 0))
            downloaded = 0
            block_size = 64 * 1024

            while True:
                buffer = response.read(block_size)
                if not buffer:
                    break
                downloaded += len(buffer)
                hasher.update(buffer)
                out_file.write(buffer)

                if progress_callback and total_size > 0:
                    progress_callback(downloaded, total_size)

        if expected_sha256:
            calculated_hash = hasher.hexdigest().lower()
            if calculated_hash != expected_sha256.strip().lower():
                try:
                    os.remove(temp_file_path)
                except OSError:
                    pass
                raise ValueError(
                    f"Errore integrità SHA-256! Atteso: {expected_sha256}, Calcolato: {calculated_hash}"
                )

        return temp_file_path

    def apply_update_and_restart(
        self, 
        zip_path: str, 
        target_dir: Optional[str] = None, 
        restart_cmd: Optional[List[str]] = None,
        preserve_extensions: Optional[List[str]] = None
    ):
        if target_dir is None:
            target_dir = os.path.abspath(os.path.dirname(sys.argv[0]))

        if restart_cmd is None:
            restart_cmd = [sys.executable] + sys.argv

        if preserve_extensions is None:
            preserve_extensions = ['.db', '.sqlite', '.sqlite3', '.csv', '.xlsx', '.env', '.ini', '.json', '.key', '.dat']

        pid = os.getpid()

        if sys.platform.startswith('win'):
            bat_path = os.path.join(tempfile.gettempdir(), f"csh_swap_{self.app_key}.bat")
            staging_dir = os.path.join(tempfile.gettempdir(), f"csh_staging_{self.app_key}")
            
            if os.path.exists(staging_dir):
                import shutil
                shutil.rmtree(staging_dir, ignore_errors=True)
            os.makedirs(staging_dir, exist_ok=True)

            with zipfile.ZipFile(zip_path, 'r') as zip_ref:
                for member in zip_ref.infolist():
                    _, ext = os.path.splitext(member.filename.lower())
                    target_file = os.path.join(target_dir, member.filename)
                    if os.path.exists(target_file) and ext in preserve_extensions:
                        continue
                    zip_ref.extract(member, staging_dir)

            target_dir_escaped = target_dir.replace('"', '""')
            staging_escaped = staging_dir.replace('"', '""')
            restart_cmd_str = subprocess.list2cmdline(restart_cmd)

            bat_content = f"""@echo off
chcp 65001 > nul
echo Aggiornamento {self.app_key} in corso...
:WAIT_LOOP
timeout /t 1 /nobreak > nul
tasklist /FI "PID eq {pid}" 2>NUL | find /I "{pid}">NUL
if "%ERRORLEVEL%"=="0" goto WAIT_LOOP

xcopy /E /Y /Q "{staging_escaped}\\*" "{target_dir_escaped}\\" > nul
rmdir /S /Q "{staging_escaped}" 2> nul
del /F /Q "{zip_path}" 2> nul
start "" {restart_cmd_str}
(goto) 2>nul & del "%~f0"
"""
            with open(bat_path, 'w', encoding='utf-8') as f:
                f.write(bat_content)

            subprocess.Popen(['cmd.exe', '/C', bat_path], close_fds=True, creationflags=0x00000008)
            sys.exit(0)
        else:
            sh_path = os.path.join(tempfile.gettempdir(), f"csh_swap_{self.app_key}.sh")
            with open(sh_path, 'w') as f:
                f.write(f"""#!/bin/sh
while kill -0 {pid} 2>/dev/null; do sleep 0.5; done
unzip -o "{zip_path}" -d "{target_dir}"
rm -f "{zip_path}"
{" ".join(restart_cmd)} &
rm -f "$0"
""")
            os.chmod(sh_path, 0o755)
            subprocess.Popen(['/bin/sh', sh_path], close_fds=True)
            sys.exit(0)


if __name__ == '__main__':
    updater = CSHUpdater(
        app_key=os.getenv("CSH_APP_KEY", "sample-app"),
        current_version=os.getenv("CSH_APP_VERSION", "1.0.0"),
        license_key=os.getenv("CSH_LICENSE_KEY", "LIC-DEMO-0001")
    )
    print(f"PC Hostname:   {updater.pc_name}")
    print(f"Windows User:  {updater.os_user}")
    print(f"Machine ID:    {updater.machine_id}")
    print(f"Licenza:       {updater.license_key}")
    
    res = updater.check_license_and_updates()
    print("Risposta Server:\n", json.dumps(res, indent=2, ensure_ascii=False))
    updater.verify_and_enforce_kill_switch(res)
