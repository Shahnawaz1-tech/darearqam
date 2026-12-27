# Changes to madrasa tables

A migration that changes a madrasa's own tables (students, fees, attendance and
so on) goes in this folder. One that changes the platform's tables (accounts,
madrasas, plans) goes in the folder above.

- `php artisan migrate` runs both kinds on the shared database.
- `php artisan madrasa:migrate` then runs the ones in this folder on every
  database that belongs to one madrasa.

Which tables are the platform's is listed in `App\Services\MadrasaDatabaseBuilder`.
A new table that is the platform's must be added there. See
`docs/SEPARATE_DATABASES.md`.
