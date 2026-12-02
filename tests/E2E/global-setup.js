import { execFileSync } from 'node:child_process';

export default function globalSetup() {
    execFileSync('php', ['artisan', 'app:demo-vehicle', 'seed'], {
        cwd: process.cwd(),
        env: {
            ...process.env,
            APP_ENV: 'testing',
            DB_CONNECTION: 'sqlite',
            DB_DATABASE: 'database/database.sqlite',
        },
        stdio: 'inherit',
    });
}
