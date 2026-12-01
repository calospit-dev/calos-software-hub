[Leggi in Italiano](README.it.md)

# Calos Software Hub

![Preview](docs/images/preview.jpg)

A self-hosted PHP/MySQL software distribution, licensing, and auto-update server with a Python CLI publisher and client updater.

## Features

- **Web Admin Panel:** Manage applications, releases, and license keys (`admin/`).
- **REST API (`api/v1/`):** Version checking (`check.php`), release downloads (`download.php`), and automated publishing (`publish.php`).
- **Python Client & Publisher (`client/`):** `csh_publisher.py` for CI/local release uploads and `csh_updater.py` for client-side update checks.
- **FTP Sync (`sync_ftp.py`):** Deploy updates to shared hosting via environment variables.

## Requirements

- PHP 8.0+ with PDO MySQL extension
- MySQL / MariaDB
- Python 3.9+ (for publisher/updater/sync scripts)

## Setup

1. Import `database.sql` into your MySQL database.
2. Copy `config/config.local.example.php` to `config/config.local.php` and fill in your database credentials and `MASTER_SECRET_KEY`.
3. Configure environment variables for `sync_ftp.py` and `client/csh_publisher.py` (`CSH_HUB_URL`, `CSH_MASTER_KEY`, `FTP_HOST`, `FTP_USER`, `FTP_PASS`).

## License

MIT

## Evolution & Changelog

- **Phase 1 — Core Licensing API:** Initial PHP/MySQL endpoints for version checking and license validation.
- **Phase 2 — Admin Panel & Python Tools:** Added web management dashboard (`admin/`), automated release publisher (`csh_publisher.py`), and client updater (`csh_updater.py`).
- **Phase 3 — Public Open-Source Release (`v1.0.0`):** Environment-based configuration, sanitized templates, and bilingual documentation.
