import { defineConfig } from 'vite'
import react from '@vitejs/plugin-react'
import tailwindcss from '@tailwindcss/vite'

// "npm run build" puts the app in Laravel's public folder, so one server runs everything.
export default defineConfig(({ command }) => ({
  plugins: [react(), tailwindcss()],
  base: command === 'build' ? '/spa/' : '/',
  build: { outDir: '../backend/public/spa', emptyOutDir: true },
  server: {
    port: 5173,
    proxy: { '/api': 'http://127.0.0.1:8765', '/sanctum': 'http://127.0.0.1:8765' },
  },
}))
