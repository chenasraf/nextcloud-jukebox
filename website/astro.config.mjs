// @ts-check
import { fileURLToPath } from 'node:url'
import { defineConfig } from 'astro/config'
import starlight from '@astrojs/starlight'
import { publishDocs } from './docs.config.mjs'

// Served at the domain root of a custom domain (public/CNAME), so `base` stays '/'.
export default defineConfig({
  site: 'https://jukebox.casraf.dev',
  trailingSlash: 'ignore',
  // Define the `@` alias here rather than via tsconfig `paths`. website/ is a
  // self-contained project nested in a repo whose root tsconfig extends a
  // package that isn't installed in this isolated env; keeping tsconfig free of
  // `paths` stops Vite from scanning ancestor tsconfigs and choking on it.
  vite: {
    resolve: {
      alias: {
        '@': fileURLToPath(new URL('./src', import.meta.url)),
      },
    },
  },
  integrations: [
    starlight({
      title: 'Jukebox',
      description:
        'The media player that lives in your Nextcloud. Music, podcasts, audiobooks, videos, radio and YouTube — one player, one queue, on a server you own.',
      logo: {
        src: './src/assets/jukebox-icon.png',
        alt: 'Jukebox',
      },
      favicon: '/brand/jukebox-icon.png',
      customCss: ['./src/styles/custom.css'],
      social: [
        {
          icon: 'github',
          label: 'GitHub',
          href: 'https://github.com/chenasraf/nextcloud-jukebox',
        },
      ],
      // The landing page is a bespoke .astro route; Starlight renders the
      // privacy policy, and the guides under /docs when publishDocs is on.
      pagefind: true,
      sidebar: !publishDocs
        ? []
        : [
            {
              label: 'Getting started',
              items: [
                { label: 'Overview', slug: 'docs' },
                { slug: 'docs/getting-started/install' },
                { slug: 'docs/getting-started/apps' },
                { slug: 'docs/getting-started/pairing' },
              ],
            },
            {
              label: 'Using Jukebox',
              items: [{ autogenerate: { directory: 'docs/using' } }],
            },
          ],
    }),
  ],
})
