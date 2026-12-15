// @ts-check
import { defineConfig } from 'astro/config';
import starlight from '@astrojs/starlight';
import rehypeBaseLinks from './plugins/rehype-base-links.mjs';

// Documentation & marketing site for the SimpleOfferwall WordPress plugin.
//
// `site` and `base` come from the environment so the same build works locally (served from `/`), on
// GitHub Pages project sites (`https://<user>.github.io/<repo>/`) and on a custom domain. The GitHub
// Actions workflow (.github/workflows/website.yml) fills them in from the repository's Pages settings.
const site = process.env.SITE_URL || undefined;
const base = process.env.SITE_BASE || '/';

export default defineConfig({
  site,
  base,
  trailingSlash: 'always',
  markdown: {
    rehypePlugins: [rehypeBaseLinks({ base })],
  },
  integrations: [
    starlight({
      title: 'SimpleOfferwall',
      description: 'Turn WordPress into a Get-Paid-To rewards portal: surveys, offers, offerwalls, payouts, fraud protection and gamification.',
      logo: { src: './src/assets/logo.svg', replacesTitle: false },
      favicon: '/favicon.svg',
      customCss: ['./src/styles/custom.css'],
      lastUpdated: false,
      tableOfContents: { minHeadingLevel: 2, maxHeadingLevel: 3 },
      sidebar: [
        {
          label: 'Getting started',
          items: [
            { label: 'Introduction', slug: 'getting-started/introduction' },
            { label: 'Installation', slug: 'getting-started/installation' },
            { label: 'Quick start: first network', slug: 'getting-started/quick-start' },
            { label: 'Go-live checklist', slug: 'getting-started/go-live-checklist' },
          ],
        },
        {
          label: 'Guides',
          items: [
            { label: 'How earning works', slug: 'guides/how-it-works' },
            { label: 'User portal', slug: 'guides/user-portal' },
            { label: 'Admin panel', slug: 'guides/admin-panel' },
            { label: 'Networks & adapters', slug: 'guides/networks' },
            { label: 'Postbacks', slug: 'guides/postbacks' },
            { label: 'Coins, rewards & payouts', slug: 'guides/money-and-payouts' },
            { label: 'Fraud prevention', slug: 'guides/fraud' },
            { label: 'Engagement & gamification', slug: 'guides/engagement' },
            { label: 'Statistics & scheduled jobs', slug: 'guides/statistics-and-cron' },
          ],
        },
        {
          label: 'Providers',
          items: [
            { label: 'Choosing providers', slug: 'providers/overview' },
            { label: 'Supported providers', slug: 'providers/directory' },
            { label: 'ayeT-Studios', slug: 'providers/ayet-studios' },
            { label: 'Adding any offerwall', slug: 'providers/any-offerwall' },
          ],
        },
        {
          label: 'Customize',
          items: [
            { label: 'Dashboard themes', slug: 'customize/themes' },
            { label: 'Building a theme', slug: 'customize/building-a-theme' },
            { label: 'Custom network adapters', slug: 'customize/adapters' },
          ],
        },
        {
          label: 'Reference',
          items: [
            { label: 'REST API', slug: 'reference/rest-api' },
            { label: 'Settings', slug: 'reference/settings' },
            { label: 'Hooks & filters', slug: 'reference/hooks' },
            { label: 'Security', slug: 'reference/security' },
            { label: 'Development', slug: 'reference/development' },
            { label: 'FAQ', slug: 'reference/faq' },
          ],
        },
      ],
    }),
  ],
});
