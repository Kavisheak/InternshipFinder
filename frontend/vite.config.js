import { defineConfig, loadEnv } from 'vite'
import react from '@vitejs/plugin-react'

// The React app calls /api/*; Vite forwards it to the PHP backend so the session
// cookie stays same-origin. Default: `php -S 127.0.0.1:8000 index.php` in backend/.
// For XAMPP set VITE_API_TARGET=http://localhost/InternBackend in frontend/.env.local
export default defineConfig(({ mode }) => {
  const env = loadEnv(mode, process.cwd(), '')
  return {
    plugins: [react()],
    server: {
      port: 5173,
      proxy: {
        '/api': { target: env.VITE_API_TARGET || 'http://127.0.0.1:8000', changeOrigin: true },
      },
    },
  }
})
