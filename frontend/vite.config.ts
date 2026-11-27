import react from '@vitejs/plugin-react'
import tailwind from '@tailwindcss/vite'
import { defineConfig, loadEnv } from 'vite'

export default defineConfig(({ mode }) => {
  const env = loadEnv(mode, process.cwd(), 'VITE_')
  return {
    plugins: [react(), tailwind()],
    base: env.VITE_BASE_PATH || (mode === 'production' ? '/inf513/grupo09sa/proyecto2/' : '/'),
    preview: {
      proxy: process.env.E2E_API_TARGET ? {
        '/local-api': {
          target: process.env.E2E_API_TARGET,
          rewrite: path => path.replace(/^\/local-api/, '/api'),
        },
      } : undefined,
    },
  }
})
