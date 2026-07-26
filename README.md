# hifibots-ai-agents

Git mirror of the **canonical master** for the HiFiBots AI Agents WordPress plugin.

The source of truth is the **WordPress.org SVN repository**
(`https://plugins.svn.wordpress.org/hifibots-ai-agents`); this GitHub repo mirrors it.

## Layout (WordPress.org SVN structure)

| Path | What |
|---|---|
| `trunk/` | current development version — becomes the next release |
| `tags/<version>/` | frozen, published releases (e.g. `tags/3.0.5/`) |
| `assets/` | WordPress.org listing assets (icon, banner, screenshots) |

## Workflow

Edit `trunk/`, bump the version in `trunk/hifibots-ai-agents.php` + `trunk/readme.txt`,
`svn cp trunk tags/<version>`, then commit to SVN (publishes to WordPress.org) and push here.

> The former dev repo `hifi-wp-wordpress-ai-agents` is retired — it carried a divergent
> CPT-UI line that was intentionally dropped. This repo (mirroring SVN) supersedes it.
