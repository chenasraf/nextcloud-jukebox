import { defineCollection } from 'astro:content'
import { glob } from 'astro/loaders'
import { docsSchema } from '@astrojs/starlight/schema'
import { publishDocs } from '../docs.config.mjs'

// Starlight's own docsLoader takes no pattern, so its glob is spelled out here to
// be able to leave the guides under docs/ out of the build.
export const collections = {
  docs: defineCollection({
    loader: glob({
      base: './src/content/docs',
      pattern: publishDocs ? '**/[^_]*.{md,mdx}' : ['**/[^_]*.{md,mdx}', '!docs/**'],
    }),
    schema: docsSchema(),
  }),
}
