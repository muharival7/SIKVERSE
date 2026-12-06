import { existsSync } from 'node:fs';
import { resolve } from 'node:path';

const envFile = resolve(process.cwd(), '.env.e2e');

if (existsSync(envFile)) {
    process.loadEnvFile(envFile);
}
