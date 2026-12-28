import { createAppConfig } from '@nextcloud/vite-config'
import { existsSync, rmSync } from 'node:fs'
import path from 'path'

// https://vite.dev/config/
export default createAppConfig(
  {
    main: path.resolve(path.join('src', 'main.ts')),
    settings: path.resolve(path.join('src', 'settings.ts')),
  },
  {
    emptyOutputDirectory: false,
    config: {
      root: 'src',
      resolve: {
        alias: {
          '@icons': path.resolve(__dirname, 'node_modules/vue-material-design-icons'),
          '@': path.resolve(__dirname, 'src'),
        },
      },
      plugins: [
        {
          name: 'clean-dist-js',
          generateBundle() {
            for (const dir of ['dist/js', 'dist/css']) {
              const p = path.resolve(__dirname, dir)
              if (existsSync(p)) {
                rmSync(p, { recursive: true })
              }
            }
          },
        },
      ],
      experimental: {
        // The preset builds runtime URLs relative to the app root, but the
        // output lives under dist/. Without the prefix every chunk preload
        // requests a missing file, and the server answers each with a full
        // PHP error page.
        renderBuiltUrl(filename, { hostType }) {
          if (hostType === 'css') {
            return path.relative('../css', `../${filename}`)
          }
          return { runtime: `window.OC.filePath('jukebox', '', 'dist/${filename}')` }
        },
      },
      build: {
        outDir: '../dist',
        manifest: true,
        cssCodeSplit: false,
        rollupOptions: {
          output: {
            entryFileNames: 'js/[name]-[hash].mjs',
            chunkFileNames: 'js/[name]-[hash].mjs',
            assetFileNames: '[ext]/[name]-[hash].[ext]',
            manualChunks(id) {
              if (id.includes('node_modules')) {
                if (id.includes('vue-material-design-icons')) return 'icons'
                if (id.includes('@nextcloud/dialogs')) return 'nextcloud-dialogs'
                if (id.includes('@nextcloud/vue')) return 'nextcloud-vue'
                if (id.includes('vue')) return 'vue'
                if (id.includes('vue-router')) return 'vue-router'
                if (id.includes('axios')) return 'axios'
                if (id.includes('video.js')) return 'video-js'
                return 'vendor' // fallback for other deps
              }
            },
          },
        },
      },
    },
  },
)
