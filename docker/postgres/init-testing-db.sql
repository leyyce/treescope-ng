-- Create a dedicated testing database alongside the development database so
-- `php artisan test` (configured via phpunit.xml) never touches dev data.
-- Mounted only in compose.dev.yaml (never in production compose.yaml).
CREATE DATABASE treescope_testing;
