<div align="center">

# 🎫 Support Operations Dashboard

**Ticket aggregation across three platforms into one unified view — two-tier caching for near-instant load times.**

[![License: MIT](https://img.shields.io/badge/License-MIT-yellow.svg?style=for-the-badge)](LICENSE)
[![PHP](https://img.shields.io/badge/PHP-777BB4?style=for-the-badge&logo=php&logoColor=white)](https://www.php.net/)
[![SQLite](https://img.shields.io/badge/SQLite-003B57?style=for-the-badge&logo=sqlite&logoColor=white)](https://www.sqlite.org/)

</div>

---

> ⚠️ **This repo is a clean, from-scratch recreation for portfolio purposes.** It reimplements the real architecture I built at THG Ingenuity, using synthetic data generated locally — no real client data, credentials, or internal endpoints anywhere in this code.

## 🎯 The Problem

The support team was juggling **three separate ticketing systems** per shift (two Ubersmith instances + Zoho Desk), with no unified view of what was actually open.

## ✨ The Solution

```
   Ubersmith #1  ─┐
   Ubersmith #2  ─┼─▶  Aggregator  ─▶  L1 cache (APCu, ~30s)
   Zoho Desk     ─┘                         │
                                             ▼
                                       L2 cache (file, ~5min)
                                             │
                                             ▼
                                       Dashboard UI
```

**Two-tier caching** is the core performance idea: an in-memory L1 cache absorbs rapid repeat requests, while a file-backed L2 cache absorbs the cost of the actual upstream API calls. This is what the "40x faster response times" figure on my site refers to.

![The dashboard, logged in as a team lead](docs/dashboard.png)

## 🚀 Features

- 🔗 **Multi-source aggregation** — pulls from all three platforms through one interface
- ⚡ **Two-tier caching** — memory + file, and the page shows which tier answered and how long it took
- 🔐 **Role-based access control** — engineer / team-lead / admin, each seeing progressively more, enforced on the server
- 🩹 **Keeps going** — if one platform is down you still get the other two, plus a notice
- 🧪 **Fully runnable locally** — synthetic data seeds automatically, no external services

## 📋 Requirements

```
✓ PHP 8.3+
✓ pdo_sqlite extension
✓ Composer
✓ APCu extension (optional, for the L1 cache)
```

## 🎮 Usage

```bash
git clone https://github.com/Nextera-Matt/support-dashboard.git
cd support-dashboard
composer install
php -S localhost:8000 -t public
```

Visit `http://localhost:8000` and pick a demo user (engineer, team lead or admin) — mock tickets seed automatically on first run.

There are no passwords: it's a user picker for the demo, not a real login. Settings, tests and the reasoning behind the caching and roles are in the [design notes](docs/design.md).

## 🛠️ Stack

<p align="center">
  <img src="https://img.shields.io/badge/PHP-777BB4?style=for-the-badge&logo=php&logoColor=white" />
  <img src="https://img.shields.io/badge/SQLite-003B57?style=for-the-badge&logo=sqlite&logoColor=white" />
</p>

## 📄 License

This project is licensed under the MIT License — see the [LICENSE](LICENSE) file.

## 📬 Support

<div align="center">

[![GitHub Issues](https://img.shields.io/github/issues/Nextera-Matt/support-dashboard)](https://github.com/Nextera-Matt/support-dashboard/issues)

[Open an Issue](https://github.com/Nextera-Matt/support-dashboard/issues) • [Visit Portfolio](https://matthodges.uk)

</div>

---

<div align="center">

**Made by [Matt Hodges](https://matthodges.uk)**

</div>
