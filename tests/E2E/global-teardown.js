import { execFileSync } from 'node:child_process';

export default function globalTeardown() {
    execFileSync('php', ['artisan', 'app:demo-vehicle', 'clear'], {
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
