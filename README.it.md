[Read in English](README.md)

# Calos Software Hub

![Preview](docs/images/preview.jpg)

Server self-hosted in PHP/MySQL per distribuzione software, gestione licenze e auto-aggiornamento, con tool CLI in Python per pubblicazione e aggiornamento client.

## Funzionalità

- **Pannello Admin Web:** gestione applicazioni, rilasci e chiavi di licenza (`admin/`).
- **API REST (`api/v1/`):** controllo versione (`check.php`), download rilasci (`download.php`) e pubblicazione automatica (`publish.php`).
- **Client & Publisher Python (`client/`):** `csh_publisher.py` per caricare rilasci e `csh_updater.py` per il controllo aggiornamenti lato client.
- **Sync FTP (`sync_ftp.py`):** deploy automatico su hosting condiviso tramite variabili d'ambiente.

## Requisiti

- PHP 8.0+ con estensione PDO MySQL
- MySQL / MariaDB
- Python 3.9+ (per gli script publisher/updater/sync)

## Configurazione

1. Importa `database.sql` nel tuo database MySQL.
2. Copia `config/config.local.example.php` in `config/config.local.php` e inserisci le tue credenziali DB e `MASTER_SECRET_KEY`.
3. Configura le variabili d'ambiente per `sync_ftp.py` e `client/csh_publisher.py` (`CSH_HUB_URL`, `CSH_MASTER_KEY`, `FTP_HOST`, `FTP_USER`, `FTP_PASS`).

## Licenza

MIT

## Evoluzione e Changelog

- **Fase 1 — API Licenze Core:** Endpoint iniziali PHP/MySQL per controllo versione e validazione licenze.
- **Fase 2 — Pannello Admin e Tool Python:** Aggiunta dashboard web (`admin/`), publisher automatico rilasci (`csh_publisher.py`) e updater client (`csh_updater.py`).
- **Fase 3 — Rilascio Open-Source (`v1.0.0`):** Configurazione tramite variabili d'ambiente, template puliti e documentazione bilingue.
