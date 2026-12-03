import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'
import { resolve } from 'path'

export default defineConfig(({ command }) => ({
  plugins: [
    vue({
      template: {
        compilerOptions: {
          // Cropper.js v2 registers custom elements (cropper-canvas, cropper-image, etc.)
          isCustomElement: (tag) => tag.startsWith('cropper-'),
        },
      },
    }),
  ],
  base: command === 'serve' ? '/dashboard/' : '/dashboard-assets/',
  build: {
    outDir: 'dist',
    emptyOutDir: true,
  },
  resolve: {
    alias: {
      '@': resolve(import.meta.dirname, 'src'),
    },
  },
  server: {
    port: 5173,
    proxy: {
      '/api': 'http://localhost:8080',
      '/sanctum': 'http://localhost:8080',
      '/storage': 'http://localhost:8080',
      '/preview': 'http://localhost:8080',
      '/go': 'http://localhost:8080',
      '/fonts': 'http://localhost:8080',
      '/build': 'http://localhost:8080',
      '/theme-presentation-media': 'http://localhost:8080',
      '/theme-assets': 'http://localhost:8080',
      '/theme-development': 'http://localhost:8080',
    },
  },
}))
