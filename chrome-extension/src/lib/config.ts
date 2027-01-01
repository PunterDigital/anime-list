import { LIVE_SERVER } from './server';

/** `npm run dev` and `npm run build:dev`. Only these can talk to another server (vite.config.ts). */
export const DEVELOPMENT = import.meta.env.MODE === 'development';

export function defaultApiBaseUrl(): string {
    return DEVELOPMENT ? 'http://localhost:8000' : LIVE_SERVER;
}
