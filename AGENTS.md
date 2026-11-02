# Repository Guidelines

This is a Laravel-based CRM application using PHP 8.1+ and Laravel 10. The frontend uses Vite for asset bundling.

## Project Structure & Module Organization

- **app/**: Core application logic following standard Laravel PSR-4 structure.
    - **Models/**: Eloquent models for database entities.
    - **Http/**: Controllers, Middleware, and Requests.
- **database/**: Contains migrations, factories, and seeders.
- **resources/**: Blade templates and frontend assets (CSS/JS).
- **routes/**: Web and API route definitions.
- **setu-UI/**: Static HTML mockups and reference UI components.
- **storage/**: Application logs and uploaded files.

## Build, Test, and Development Commands

### Backend (Laravel)
- **Start Server**: `php artisan serve`
- **Run Migrations**: `php artisan migrate`
- **Seed Database**: `php artisan db:seed`
- **Tinker**: `php artisan tinker`
- **Clear Cache**: `php artisan optimize:clear`

### Frontend (Vite)
- **Development**: `npm run dev`
- **Production Build**: `npm run build`

### Testing
- **Run all tests**: `php artisan test` or `./vendor/bin/phpunit`
- **Run a single test**: `php artisan test --filter NameOfTest`

## Coding Style & Naming Conventions

- **PHP**: Follows Laravel standards, enforced by **Laravel Pint**.
- **Indentation**: 4 spaces (defined in `.editorconfig`).
- **Formatting**: Run `vendor/bin/pint` to fix PHP code style issues.
- **Naming**: Use camelCase for methods and variables, PascalCase for classes and models.

## Testing Guidelines

- **Framework**: PHPUnit 10.
- **Structure**: Tests are divided into `tests/Unit` and `tests/Feature`.
- **Naming**: Test files must end with `Test.php`.

## Commit & Pull Request Guidelines

- **Commit Messages**: Concise and descriptive (e.g., "lead add bug fix", "calendar js updated").
- **Workflow**: Merges are typically handled via Pull Requests from feature branches to `stag` or `main`.
