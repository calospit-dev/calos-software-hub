"""
======================================================================
Calos Software Hub — Generatore Pacchetto di Deploy (ZIP)
======================================================================
Crea un archivio compatto 'calos-software-hub-deploy.zip' pronto per
essere caricato via cPanel File Manager o FTP ed estratto con un click.
"""

import os
import zipfile

PROJECT_DIR = os.path.dirname(os.path.abspath(__file__))
OUTPUT_ZIP = os.path.join(PROJECT_DIR, "calos-software-hub-deploy.zip")

EXCLUDE_FILES = [
    "calos-software-hub-deploy.zip",
    "pack_release.py",
    "test_deploy_check.py",
]

EXCLUDE_DIRS = [
    ".git",
    ".idea",
    ".vscode",
    "__pycache__",
]

def pack():
    print(f"📦 Creazione archivio di deploy: {os.path.basename(OUTPUT_ZIP)} ...")
    count = 0
    with zipfile.ZipFile(OUTPUT_ZIP, 'w', zipfile.ZIP_DEFLATED) as zf:
        for root, dirs, files in os.walk(PROJECT_DIR):
            dirs[:] = [d for d in dirs if d not in EXCLUDE_DIRS]
            for file in files:
                if file in EXCLUDE_FILES or file.endswith('.pyc'):
                    continue
                full_path = os.path.join(root, file)
                rel_path = os.path.relpath(full_path, PROJECT_DIR)
                zf.write(full_path, rel_path)
                count += 1
                print(f"  + Aggiunto: {rel_path}")

    size_kb = os.path.getsize(OUTPUT_ZIP) / 1024
    print("=" * 60)
    print(f"✅ Pacchetto completato con successo: {count} file inclusi ({size_kb:.1f} KB)")
    print(f"📍 Posizione file: {OUTPUT_ZIP}")
    print("=" * 60)

if __name__ == '__main__':
    pack()
