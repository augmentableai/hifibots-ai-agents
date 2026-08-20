# HiFiBots AI Agents — AI Content, Chatbot & Inline Editor for WordPress

**A fleet of AI agents inside WordPress.** Publish AI-written content, auto-build custom post types and ACF fields, edit any page in place, and run a RAG chatbot trained on your own content — all from one plugin.

[**⬇ Install from WordPress.org**](https://wordpress.org/plugins/hifibots-ai-agents/) · [**Website**](https://wp.hifibots.com) · [**Why HiFi-WP**](https://wp.hifibots.com/why-hifibots) · [**Pricing**](https://wp.hifibots.com/pricing-plans) · [**Companion Chrome extension**](https://chromewebstore.google.com/detail/research-clips-by-hifi-wp/hmjodffeimojpececdicinlooldjhnij)

By [Augmentable LLC](https://augmentable.ai) · GPLv2 or later · Requires WordPress 6.2+ and PHP 7.4+

---

## What this plugin does on your site

| Capability | What it means in WordPress |
|---|---|
| **Publishing endpoint** | Agents create and update posts, pages, and custom post types with real titles, meta, excerpts, taxonomies, and ACF values |
| **Content structure builder** | Custom post types and ACF field groups created in ACF's own store, so they show up under **ACF → Post Types** (free ACF works) |
| **Riverstep inline editor** | Block-accurate AI edits to Gutenberg content on the published page, for the roles you allow |
| **Onsite chatbot** | A bubble that answers from your indexed content, plus `[hifibots_chat]` for a hosted agent |
| **Instant RAG indexing** | Publish or update a watched post and the chatbot's knowledge base refreshes itself |
| **Affiliate link handling** | Cloaked `/go/{slug}` redirects with server-side click reporting; outbound click analytics opt-in and OFF by default |
| **Knowledge base layout** | Two-column docs template with nav tree, breadcrumbs, section indexes, prev/next, and four KB shortcodes |

## The agent fleet

Each agent runs on your HiFiBots account and publishes through this plugin.

| Agent | What it does |
|---|---|
| [Quick Poster](https://wp.hifibots.com/wordpress-ai-agents/content-creation-and-editing/quick_poster_agent) | Research-grounded posts and pages in your brand voice, published straight to your site |
| [CPT & ACF Creator](https://wp.hifibots.com/wordpress-ai-agents/content-planning-and-structure/integrated_cpt_acf_creator) | Describe a content type in plain English; it builds the post type and ACF field group |
| [Chatbots, AI & Live Assistant (RAG)](https://wp.hifibots.com/wordpress-ai-agents/rag-chatbots/wordpress_rag_chatbot) | Answers visitors from *your* content, with handoff to a live human |
| [Inline Editor](https://wp.hifibots.com/wordpress-ai-agents/content-creation-and-editing/riverstep_inline_editor) | Select a block on a live page, say what to change, it rewrites in place |
| [CTA, Affiliates & Monetization](https://wp.hifibots.com/wordpress-ai-agents/content-monetization/cta_affiliates_and_monetization_agent) | CTAs, cloaked affiliate redirects, monetization woven in at write time |
| [SEO / GEO / AEO Optimization](https://wp.hifibots.com/wordpress-ai-agents/content-monetization/seo_aeo_geo_optimization_and_rankings) | Keyword clusters, internal linking, question-shaped headings, FAQ schema |
| [Brand Voice](https://wp.hifibots.com/wordpress-ai-agents/content-planning-and-structure/brand_voice_agent) | Learns how you write once; every other agent inherits it |
| [Content Scheduling & Distribution](https://wp.hifibots.com/wordpress-ai-agents/content-planning-and-structure/editorial_calendar_agent) | An editorial calendar that fills itself, with recurring schedules and quota-aware queues |
| [Viral / Breaking News](https://wp.hifibots.com/wordpress-ai-agents/content-creation-and-editing/viral_breaking_news_live_coverage_agent) | High-frequency coverage while the search interest is still there |
| [Multi-Lingual Translation](https://wp.hifibots.com/wordpress-ai-agents/content-creation-and-editing/translation_agent) | Translated pages with structure and fields intact |
| [Social Media Lore](https://wp.hifibots.com/wordpress-ai-agents/content-creation-and-editing/social_media_lore_agent) | Turns Reddit threads, YouTube videos, and social discussions into readable posts |
| [Research Clipper](https://chromewebstore.google.com/detail/research-clips-by-hifi-wp/hmjodffeimojpececdicinlooldjhnij) | Chrome extension: clip pages, PDFs, and cropped screenshots into collections agents write from |

[Browse the full catalog](https://wp.hifibots.com/wordpress-ai-agents) · [Watch the agents work](https://wp.hifibots.com/wordpress-ai-agents/demos)

The plugin is the WordPress end of the [HiFiBots](https://wp.hifibots.com) platform — the AI-first content system behind the HiFi-WP product line.

## Why an agent fleet instead of one AI?

A blog post, a live news update, a translated page, and a structured product catalog are not the same job. HiFiBots runs a **specialist agent for each**, sharing one keyword and internal-linking spine — so the topic you plan becomes the page you publish, the link you route, and the answer your chatbot gives.

## Built for AI search (AEO / GEO)

Content published through HiFiBots is structured to be **quoted by AI answer engines**: question-shaped headings, short extractable answers, and `FAQPage` structured data emitted automatically at publish time. That is the on-page work that earns citations in AI Overviews, ChatGPT, and Perplexity — as opposed to tools that only *measure* whether you got cited.

## Frequently asked questions

**What is HiFiBots AI Agents?**
A WordPress plugin that connects your site to the HiFiBots AI agent platform, so AI agents can publish content, build your content structure, edit pages in place, and answer visitor questions from your own content.

**Is it a chatbot plugin or an AI content plugin?**
Both. The same content the agents publish is what the on-site chatbot answers from, and the same keyword plan routes the internal links.

**Does the chatbot use my own content?**
Yes — it is retrieval-augmented (RAG). Your selected posts, pages, and custom post types are indexed, and answers come from that content. The index refreshes automatically when watched content changes.

**Does it work with Advanced Custom Fields?**
Yes, including the free version. Custom post types are created in ACF's own store via `acf_update_post_type`, so they appear in the **ACF → Post Types** dashboard. Sites without ACF fall back to native registration.

**Does it require an account?**
Yes. The plugin installs and every setting stays accessible, but AI publishing, the inline editor's AI assist, the chatbot, and indexing require a HiFi-WP account and API key from [wp.hifibots.com](https://wp.hifibots.com).

**Can agencies use it across client sites?**
Yes — multiple sites under one account, team seats, and a fully white-labeled platform. Install on each client site and connect it with that site's key.

## Install

From your WordPress admin: **Plugins → Add New → search "HiFiBots"**, or [download from WordPress.org](https://wordpress.org/plugins/hifibots-ai-agents/).

Then open **Settings → HiFi-WP**, paste your API key and Site ID from [wp.hifibots.com/downloads](https://wp.hifibots.com/downloads), and save. The connection verifies itself.

## Privacy & external services

The plugin talks to HiFiBots services operated by Augmentable LLC. Nothing is sent until you configure an API key and enable a feature; outbound click analytics is opt-in and off by default. Full disclosure lives in [`trunk/readme.txt`](trunk/readme.txt) under **External Services**, plus the [terms](https://wp.hifibots.com/terms) and [privacy policy](https://wp.hifibots.com/privacy).

---

## For developers — repository layout

This repo is the **git mirror of the canonical master**, which is the WordPress.org SVN repository (`https://plugins.svn.wordpress.org/hifibots-ai-agents`).

| Path | What |
|---|---|
| `trunk/` | current development version — becomes the next release |
| `tags/<version>/` | frozen, published releases (e.g. `tags/3.0.5/`) |
| `assets/` | WordPress.org listing assets (icon, banner, screenshots) |

**Release workflow:** edit `trunk/`, bump the version in `trunk/hifibots-ai-agents.php` **and** `trunk/readme.txt`, `svn cp trunk tags/<version>`, commit to SVN (this publishes to WordPress.org), then push here.

> The former dev repo `hifi-wp-wordpress-ai-agents` is retired — it carried a divergent CPT-UI line that was intentionally dropped. This repo (mirroring SVN) supersedes it.

## Trademarks

**HiFiBots AI Agents is an independent third-party plugin from Augmentable LLC. It is not affiliated with, endorsed by, sponsored by, or in any way officially connected to the WordPress Foundation, WordPress.org, WordPress.com, Automattic Inc., or the WordPress open-source project.**

WordPress® and the WordPress logo are registered trademarks of the [WordPress Foundation](https://wordpressfoundation.org/trademark-policy/). WooCommerce®, Jetpack®, and WordPress.com® are trademarks of Automattic Inc. ACF, Pretty Links, and ThirstyAffiliates are trademarks of their respective owners. Google Chrome and Chrome Web Store are trademarks of Google LLC. All names are used **nominatively and descriptively** — to state what this plugin works with — and imply no affiliation or endorsement.

Full statement: [Trademarks and Non-Affiliation](https://wp.hifibots.com/terms#trademarks).

## Related

* [Research Clips](https://chromewebstore.google.com/detail/research-clips-by-hifi-wp/hmjodffeimojpececdicinlooldjhnij) — companion Chrome extension: clip pages, PDFs, and screenshots into collections that feed publishing pipelines
* [HiFi-WP](https://wp.hifibots.com) — the platform: SEO/AEO keyword clusters, internal linking, monetization, and the agent fleet
* [Augmentable](https://augmentable.ai) — the company
