"""
======================================================================
Calos Software Hub — Script di Pubblicazione Rapida da Progetto (CLI)
Autore: Calogero Pitrone (Calos) — https://www.calospit.com/
======================================================================
Permette di rilasciare una nuova versione direttamente dalla cartella
di un qualsiasi progetto desktop su Calos Software Hub in 1 solo comando!

USO DA RIGA DI COMANDO:
python csh_publisher.py --app bustepaga --version 4.1.0 --file ./dist/app.zip --changelog "Novità..."
oppure eseguito interattivamente senza argomenti.
======================================================================
"""

import os
import sys
import json
import zipfile
import tempfile
import argparse
import urllib.request
import urllib.parse
from typing import Optional, List

DEFAULT_HUB_URL = os.getenv("CSH_HUB_URL", "http://localhost/hub")
MASTER_SECRET_KEY = os.getenv("CSH_SECRET_KEY", "")


def create_zip_from_dir(dir_path: str, output_zip: str, exclude_exts: Optional[List[str]] = None) -> str:
    """Comprime una directory sorgente in formato zip escludendo file inutili."""
    if exclude_exts is None:
        exclude_exts = ['.git', '__pycache__', '.pyc', '.tmp', 'venv', '.env']

    print(f"📦 Compressione directory '{dir_path}' in corso...")
    with zipfile.ZipFile(output_zip, 'w', zipfile.ZIP_DEFLATED) as zf:
        for root, dirs, files in os.walk(dir_path):
            dirs[:] = [d for d in dirs if d not in exclude_exts]
            for file in files:
                if any(file.endswith(ext) for ext in exclude_exts):
                    continue
                full_path = os.path.join(root, file)
                rel_path = os.path.relpath(full_path, dir_path)
                zf.write(full_path, rel_path)
    return output_zip


def publish_release(
    app_key: str,
    version: str,
    changelog: str,
    file_path: str,
    hub_url: str = DEFAULT_HUB_URL,
    secret_key: str = MASTER_SECRET_KEY,
    is_mandatory: bool = False,
    app_name: Optional[str] = None
) -> dict:
    """Carica e pubblica una nuova versione via API REST v1."""
    endpoint = f"{hub_url.rstrip('/')}/api/v1/publish.php"

    if not os.path.isfile(file_path):
        raise FileNotFoundError(f"File non trovato: {file_path}")

    # Costruzione corpo multipart/form-data nativo in Python standard
    boundary = "----WebKitFormBoundary7MA4YWxkTrZu0gW"
    body = bytearray()

    fields = {
        'secret_key': secret_key,
        'app_key': app_key,
        'version': version,
        'changelog': changelog,
        'is_mandatory': '1' if is_mandatory else '0'
    }
    if app_name:
        fields['app_name'] = app_name

    for name, value in fields.items():
        body.extend(f"--{boundary}\r\n".encode('utf-8'))
        body.extend(f'Content-Disposition: form-data; name="{name}"\r\n\r\n'.encode('utf-8'))
        body.extend(f"{value}\r\n".encode('utf-8'))

    # Aggiunta file binario
    filename = os.path.basename(file_path)
    body.extend(f"--{boundary}\r\n".encode('utf-8'))
    body.extend(f'Content-Disposition: form-data; name="package"; filename="{filename}"\r\n'.encode('utf-8'))
    body.extend(b'Content-Type: application/octet-stream\r\n\r\n')
    with open(file_path, 'rb') as f:
        body.extend(f.read())
    body.extend(b'\r\n')
    body.extend(f"--{boundary}--\r\n".encode('utf-8'))

    print(f"🚀 Invio pacchetto '{filename}' ({len(body) / 1024:.1f} KB) a {endpoint} ...")

    req = urllib.request.Request(
        endpoint,
        data=bytes(body),
        headers={
            'Content-Type': f'multipart/form-data; boundary={boundary}',
            'X-CSH-Secret': secret_key,
            'User-Agent': 'CSH-Publisher-CLI/1.0'
        }
    )

    try:
        with urllib.request.urlopen(req, timeout=60) as res:
            res_data = json.loads(res.read().decode('utf-8'))
            return res_data
    except urllib.error.HTTPError as e:
        error_body = e.read().decode('utf-8')
        try:
            return json.loads(error_body)
        except Exception:
            return {'status': 'error', 'http_code': e.code, 'message': error_body}
    except Exception as e:
        return {'status': 'error', 'message': str(e)}


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description="Pubblica una nuova versione su Calos Software Hub")
    parser.add_argument('--url', default=DEFAULT_HUB_URL, help="URL base dell'Hub (o env CSH_HUB_URL)")
    parser.add_argument('--secret', default=MASTER_SECRET_KEY, help="Master Secret Key (o env CSH_SECRET_KEY)")
    parser.add_argument('--app', help="Chiave applicazione (es. sample-app)")
    parser.add_argument('--version', help="Versione semantica (es. 1.2.0)")
    parser.add_argument('--file', help="Percorso del file .zip o .exe")
    parser.add_argument('--dir', help="Oppure percorso di una cartella da zippare al volo")
    parser.add_argument('--changelog', help="Note di rilascio")
    parser.add_argument('--mandatory', action='store_true', help="Contrassegna come obbligatorio")

    args = parser.parse_args()
    if not args.secret:
        raise SystemExit("Errore: specificare --secret oppure impostare la variabile d'ambiente CSH_SECRET_KEY.")

    app_key = args.app or input("Chiave applicazione (es. sample-app): ").strip()
    version = args.version or input("Numero versione (es. 1.2.0): ").strip()
    
    file_to_send = args.file
    if not file_to_send and args.dir:
        temp_zip = os.path.join(tempfile.gettempdir(), f"{app_key}_v{version}.zip")
        file_to_send = create_zip_from_dir(args.dir, temp_zip)
    elif not file_to_send:
        file_to_send = input("Percorso del pacchetto ZIP/EXE: ").strip().strip('"')

    changelog = args.changelog or input("Changelog / Note di rilascio: ").strip()

    result = publish_release(
        app_key=app_key,
        version=version,
        changelog=changelog,
        file_path=file_to_send,
        hub_url=args.url,
        secret_key=args.secret,
        is_mandatory=args.mandatory
    )

    print("\n" + "=" * 60)
    print("RISULTATO:")
    print(json.dumps(result, indent=2, ensure_ascii=False))
    print("=" * 60)
