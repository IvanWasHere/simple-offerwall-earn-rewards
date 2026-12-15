/**
 * Prefix Astro's `base` onto root-relative links in Markdown/MDX content, so pages work when the site is
 * served from a sub-path (GitHub Pages project sites: https://<user>.github.io/<repo>/).
 *
 * Handles plain HTML elements (Markdown links/images) and MDX JSX elements (<img>, <LinkCard href>, …).
 * Leaves protocol-relative (//…), absolute (https://…), hash (#…) and already-prefixed URLs untouched.
 */
export default function rehypeBaseLinks({ base = '/' } = {}) {
  const prefix = base.replace(/\/+$/, '');
  if (!prefix) return () => {};

  const fix = (url) =>
    typeof url === 'string' && url.startsWith('/') && !url.startsWith('//') && url !== prefix && !url.startsWith(prefix + '/')
      ? prefix + url
      : url;

  const walk = (node) => {
    if (node.type === 'element' && node.properties) {
      for (const key of ['href', 'src', 'srcSet', 'poster']) {
        if (key in node.properties) node.properties[key] = fix(node.properties[key]);
      }
    }
    if ((node.type === 'mdxJsxFlowElement' || node.type === 'mdxJsxTextElement') && Array.isArray(node.attributes)) {
      for (const attr of node.attributes) {
        if (attr.type === 'mdxJsxAttribute' && ['href', 'src', 'link'].includes(attr.name)) attr.value = fix(attr.value);
      }
    }
    if (node.children) node.children.forEach(walk);
  };

  return () => (tree) => walk(tree);
}
