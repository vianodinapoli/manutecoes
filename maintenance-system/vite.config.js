import os from 'node:os';
import { defineConfig, loadEnv } from 'vite';
import laravel from 'laravel-vite-plugin';

// IP deste computador na rede. Muda quando o router o muda, por isso não fica escrito à mão.
function ipDaRede() {
    return Object.values(os.networkInterfaces()).flat()
        .find((i) => i.family === 'IPv4' && !i.internal)?.address ?? 'localhost';
}

export default defineConfig(({ mode }) => {
    // VITE_DEV_HOST no .env serve para forçar um IP (ex.: computador com várias redes)
    const host = loadEnv(mode, process.cwd(), '').VITE_DEV_HOST || ipDaRede();

    return {
        plugins: [
            laravel({
                input: ['resources/css/app.css', 'resources/js/app.js'],
                refresh: true,
            }),
        ],
        server: {
            host: '0.0.0.0', // Faz o Vite ouvir em todos os endereços da rede
            hmr: { host },
            cors: {
                origin: [/^https?:\/\/(localhost|127\.0\.0\.1|\[::1\])(:\d+)?$/, new RegExp(`^https?://${host.replaceAll('.', '\\.')}(:\\d+)?$`)],
            },
        },
    };
});
