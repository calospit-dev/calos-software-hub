"""
======================================================================
Calos Software Hub — Sincronizzazione FTP Diretta su Aruba
======================================================================
"""

import os
import ftplib

FTP_HOST = os.getenv('CSH_FTP_HOST', '')
FTP_USER = os.getenv('CSH_FTP_USER', '')
FTP_PASS = os.getenv('CSH_FTP_PASS', '')
REMOTE_BASE = os.getenv('CSH_FTP_REMOTE_BASE', '/hub')
LOCAL_ROOT = os.path.dirname(os.path.abspath(__file__))

EXCLUDE_NAMES = {
    'calos-software-hub-deploy.zip',
    'pack_release.py',
    'sync_ftp.py',
    'config.local.php',
    '.env',
    '.git',
    '__pycache__',
}

def sync():
    if not all([FTP_HOST, FTP_USER, FTP_PASS]):
        raise SystemExit("Errore: impostare CSH_FTP_HOST, CSH_FTP_USER e CSH_FTP_PASS nelle variabili d'ambiente.")
    ftp = ftplib.FTP(FTP_HOST, timeout=30)
    ftp.login(FTP_USER, FTP_PASS)
    print(f"Connesso al server FTP ({FTP_HOST})...")

    def ensure_dir(remote_dir):
        parts = [p for p in remote_dir.replace('\\', '/').split('/') if p]
        curr = ''
        for p in parts:
            curr += '/' + p
            try:
                ftp.cwd(curr)
            except ftplib.error_perm:
                try:
                    ftp.mkd(curr)
                    print(f"  + Creata cartella: {curr}")
                    ftp.cwd(curr)
                except Exception as e:
                    print(f"  ! Attenzione mkdir {curr}: {e}")

    uploaded_count = 0

    for root, dirs, files in os.walk(LOCAL_ROOT):
        dirs[:] = [d for d in dirs if d not in EXCLUDE_NAMES]
        rel_path = os.path.relpath(root, LOCAL_ROOT)
        
        if rel_path == '.':
            target_remote = REMOTE_BASE
        else:
            target_remote = REMOTE_BASE + '/' + rel_path.replace('\\', '/')

        ensure_dir(target_remote)
        ftp.cwd(target_remote)

        for filename in files:
            if filename in EXCLUDE_NAMES or filename.endswith('.pyc'):
                continue
            local_file = os.path.join(root, filename)
            file_size_kb = os.path.getsize(local_file) / 1024
            
            with open(local_file, 'rb') as fp:
                ftp.storbinary(f'STOR {filename}', fp)
                uploaded_count += 1
                print(f"  ✓ [{file_size_kb:5.1f} KB] {target_remote}/{filename}")

    ftp.quit()
    print("=" * 65)
    print(f"SINCRONIZZAZIONE COMPLETATA: {uploaded_count} file caricati su {REMOTE_BASE}")
    print("=" * 65)

if __name__ == '__main__':
    sync()
