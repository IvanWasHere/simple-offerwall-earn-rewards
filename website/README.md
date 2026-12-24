# SimpleOfferwall website

Documentation and marketing site for the SimpleOfferwall plugin, built with [Astro](https://astro.build) and [Starlight](https://starlight.astro.build).

```bash
npm install
npm run dev       # http://localhost:4321
npm run build     # static site → dist/
npm run preview   # serve dist/ locally
```

## Structure

| Path | What |
| --- | --- |
| `astro.config.mjs` | Site title, logo, **sidebar**; set `site` (and `base`) before deploying |
| `src/content/docs/index.mdx` | Landing page |
| `src/content/docs/getting-started/` | Introduction, installation, quick start, go-live checklist |
| `src/content/docs/tutorials/` | Step-by-step tutorials: connecting providers, running the site |
| `src/content/docs/guides/` | How earning works, portal, admin, networks, postbacks, money, fraud, engagement, stats & cron |
| `src/content/docs/providers/` | Choosing providers, provider directory, ayeT-Studios, adding any offerwall |
| `src/content/docs/customize/` | Dashboard themes, building a theme, custom adapters |
| `src/content/docs/reference/` | REST API, settings, hooks, security, development, FAQ |
| `src/styles/custom.css` | Brand colours and landing-page components |
| `src/components/Shot.astro` | Framed screenshot that opens full size |
| `src/assets/` | Logo |
| `public/screenshots/` | Screenshots (copies of `../docs/screenshots` + theme previews) |

When plugin screenshots change, re-copy them: `cp ../docs/screenshots/*.jpg public/screenshots/`.

## Deploying to GitHub Pages

The workflow `.github/workflows/website.yml` (in the repository root) builds this folder and publishes it to GitHub Pages on every push to `main` that touches `website/`. You can also run it by hand from the Actions tab.

**One-time setup:** in the repository, open *Settings → Pages → Build and deployment* and set **Source** to **GitHub Actions**.

The site is then published at `https://ivanwashere.github.io/simple-offerwall-earn-rewards/`.

### How the base path works

GitHub Pages serves project sites from a sub-path (`/<repo>/`). `astro.config.mjs` reads two environment variables, which the workflow fills in from the Pages configuration:

| Variable | Example | Default (local) |
| --- | --- | --- |
| `SITE_URL` | `https://ivanwashere.github.io` | none |
| `SITE_BASE` | `/simple-offerwall-earn-rewards/` | `/` |

`plugins/rehype-base-links.mjs` prefixes the base onto every root-relative link and image in the content. So keep writing links as `/guides/postbacks/` and images as `/screenshots/x.jpg`. The exception is links in page **frontmatter** (e.g. hero buttons), which must be relative (`guides/postbacks/`).

To preview a production build exactly as GitHub Pages serves it:

```bash
SITE_URL=https://ivanwashere.github.io SITE_BASE=/simple-offerwall-earn-rewards/ npm run build
mkdir -p /tmp/gh && rm -rf /tmp/gh/simple-offerwall-earn-rewards && cp -R dist /tmp/gh/simple-offerwall-earn-rewards
python3 -m http.server 8080 -d /tmp/gh   # → http://localhost:8080/simple-offerwall-earn-rewards/
```

**Custom domain:** add it under *Settings → Pages → Custom domain*. The workflow then builds with base `/` automatically, so no code changes are needed.

The output in `dist/` is fully static and also works on any other static host (Netlify, Vercel, Cloudflare Pages, S3). Search is built in (Pagefind).
