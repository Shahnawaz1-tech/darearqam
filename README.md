# Madrasa Dar-e-Arqam Management System

A web-based management platform for madrasas, built with Laravel, React and Inertia. It brings admissions, academics, attendance, finance and daily operations into a shared workspace for administrators, teachers, students and parents.

## Features

| Area | Capabilities |
| --- | --- |
| Admissions | Applications, document review, assessments, interviews and enrollment |
| Academics | Sessions, classes, sections, subjects, teacher assignments and promotions |
| Attendance | Daily and session registers, QR check-in, leave requests and reports |
| Teaching | Timetables, homework, class diaries, syllabus coverage and remarks |
| Exams | Exam scheduling, marks, results, rechecks and printable documents |
| Finance | Fee invoices, payments, salaries, donations, expenses and cash books |
| Operations | Library lending, hostel management, notifications and messaging |
| Portals | Student, teacher and parent views, plus platform management for multiple madrasas |
| Mobile | Responsive navigation, installable PWA and saved offline attendance workflows |

The interface supports English, Urdu and Arabic, including right-to-left layouts.

## Technology

- **Backend** — PHP 8.4+, Laravel 13, Laravel Fortify and Reverb
- **Frontend** — React 19, TypeScript, Inertia 3 and Tailwind CSS 4
- **Build** — Vite Plus and Laravel Vite integration
- **Data** — Laravel-supported databases, with SQLite for local setup
- **Testing** — Pest, PHPUnit and Vitest

## Local setup

### Prerequisites

- PHP 8.4 or newer and Composer 2
- Node.js 22 or newer and npm 10 or newer
- SQLite with the PHP SQLite extension for the default local database

### Installation

From the project directory, run the following in PowerShell.

```powershell
composer install
Copy-Item .env.example .env
php artisan key:generate
New-Item -ItemType File database/database.sqlite
php artisan migrate
php artisan db:seed
npm ci
npm run build
php artisan optimize:clear
php artisan serve
```

Open [http://127.0.0.1:8000](http://127.0.0.1:8000). If an environment file or database already exists, keep it and skip the corresponding creation command.

The default seeder does not create demo records. To bootstrap an administrator, set `BOOTSTRAP_ADMIN_EMAIL` and `BOOTSTRAP_ADMIN_PASSWORD` in the environment before seeding. The password must contain at least 14 characters. See the [detailed setup notes](docs/PROJECT_SETUP.md) for optional demo data and integrations.

## Development

Run the application and frontend development server in separate terminals.

```powershell
php artisan serve
```

```powershell
npm run dev
```

For queued notifications, run a worker in another terminal.

```powershell
php artisan queue:work --tries=3
```

### Checks

```powershell
php artisan test
npm run test
npm run types:check
npm run check
npm run build
```

## Mobile PWA

Build production assets with `npm run build` and open the deployed HTTPS site on a phone. The service worker runs in production builds. On Android, use the browser install prompt or Chrome’s **Install app** menu. On iPhone or iPad, use Safari’s **Share → Add to Home Screen**. The mobile navigation drawer includes **Install on mobile** for help.

Prepare an offline profile while connected before using saved attendance without a connection. Available offline workflows depend on the prepared profile and device.

## Project structure

```text
app/                 Laravel models, controllers, services and jobs
database/            Migrations, factories and seeders
resources/js/        React pages, components, layouts and translations
resources/css/       Shared styles and theme tokens
resources/views/     Blade layouts and printable documents
routes/              Application routes
public/              Public entry point, PWA manifest and service worker
tests/               Backend and frontend tests
docs/                Architecture, workflows and operations guides
```

## Documentation

- [Detailed setup and integrations](docs/PROJECT_SETUP.md)
- [Architecture](docs/ARCHITECTURE.md)
- [Madrasa workflows](docs/MADRASA_WORKFLOWS.md)
- [Attendance](docs/ATTENDANCE.md)
- [Deployment guide](docs/DEPLOYMENT_GUIDE.md)
- [Madrasa domains](docs/DOMAINS.md)
- [Separate databases](docs/SEPARATE_DATABASES.md)
- [Online payments](docs/ONLINE_PAYMENTS.md)
- [Backups](docs/BACKUPS.md)

## Production

Follow the [deployment guide](docs/DEPLOYMENT_GUIDE.md) for server setup, database migrations, queue workers, scheduled tasks and updates. The web server’s document root should point to `public/`. Build the frontend for each release and use the deployed HTTPS address for mobile installation.
