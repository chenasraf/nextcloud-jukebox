// The guides under src/content/docs/docs/ stay out of the build, and out of the
// Starlight sidebar, unless this is true. Both astro.config.mjs and
// src/content.config.ts read it, since the sidebar fails the build when it names
// a page the content collection left out.
export const publishDocs = false
