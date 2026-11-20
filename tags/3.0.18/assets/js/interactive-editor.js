/**
 * HiFi-WP Riverstep — Inline Interactive Editor (zero-config).
 *
 * Two lanes, no manual tagging required:
 *   1. Body lane     — the main post_content area is editable in place on any
 *                      post/page (manual or AI). Saved via wp_update_post.
 *   2. ACF lane      — wysiwyg/textarea fields are auto-wrapped server-side with
 *                      `.hifi-editable[data-hifi-acf-field]` markers and edited
 *                      in place. Every ACF field type (number/select/etc.) is
 *                      editable through the contextual Fields panel.
 *
 * "Step into the river": hover highlights an editable region, click to edit it
 * directly on the page, click away and it saves. Drag-selecting text pops a
 * floating toolbar (Edit / AI edit):
 *   - inside ONE block/field → the AI result is spliced into the live range and
 *     that single unit is saved by its block path.
 *   - across MULTIPLE sibling blocks (same parent, contiguous run) → AI-only;
 *     the selected run is rewritten in one server-side RANGE edit (block_path
 *     .. block_path_end) that re-parses the AI HTML into real sibling blocks,
 *     then the page reloads because downstream paths shift. Selections never
 *     overwrite the whole post_content — only discrete blocks by path.
 *
 * SAFE-LANE CONTRACT: we only ever edit units that map 1:1 back to a discrete
 * source unit — a single Gutenberg block (replaced by its dotted block PATH)
 * or a single ACF field (written via update_field). Blocks are addressed by a
 * stable path the server stamps on render: "3" for a top-level block, "3.1" for
 * a block nested inside the section's core/group. Section groups themselves are
 * marked (data-hifi-section) but are NOT leaf-edit targets — they let us reach
 * the elements inside a section; whole-section rewrites are handled upstream.
 * We deliberately do NOT read back the rendered innerHTML of the whole content
 * container, because that DOM is the OUTPUT of the_content filters (social share
 * rows, related posts, ads, TOC, affiliate disclaimers, …). Saving it back to
 * post_content double-bakes that injected markup and corrupts the post on every
 * save. Classic / page-builder pages with no safe target are sent to the
 * WordPress editor instead.
 */
(function () {
  'use strict';

  function ready(fn) {
    if (document.readyState !== 'loading') {
      fn();
    } else {
      document.addEventListener('DOMContentLoaded', fn);
    }
  }

  ready(function () {
    if (typeof hifibotsEdConfig === 'undefined') {
      return;
    }

    var CFG = hifibotsEdConfig;
    var ACF_TYPES = typeof hifibotsEdAcf !== 'undefined' && hifibotsEdAcf ? hifibotsEdAcf : {};
    var ACF_PANEL =
      typeof hifibotsEdACF !== 'undefined' && hifibotsEdACF && Array.isArray(hifibotsEdACF.fields)
        ? hifibotsEdACF.fields
        : [];

    var RICH_TYPES = { wysiwyg: 1, textarea: 1, post_content: 1 };

    // Friendly labels for the per-block body lane (Gutenberg posts).
    var BLOCK_LABELS = {
      'core/paragraph': 'Paragraph',
      'core/heading': 'Heading',
      'core/list': 'List',
      'core/quote': 'Quote',
    };

    // Return an element's outerHTML with all editor-only markers stripped, so the
    // saved block markup is exactly what a clean source block would contain.
    function cleanOuterHtml(el) {
      var clone = el.cloneNode(true);
      clone.removeAttribute('contenteditable');
      clone.removeAttribute('data-hifi-block-path');
      clone.removeAttribute('data-hifi-block-index');
      clone.removeAttribute('data-hifi-block-name');
      clone.removeAttribute('data-hifi-section');
      clone.removeAttribute('data-hifi-post-id');
      clone.removeAttribute('data-hifi-body');
      // Drop caret-filler <br>s injected during manual line-break editing so
      // they never persist as spurious trailing blank lines.
      var fillers = clone.querySelectorAll('br[data-hifi-filler]');
      Array.prototype.forEach.call(fillers, function (b) {
        if (b.parentNode) b.parentNode.removeChild(b);
      });
      clone.classList.remove(
        'hifi-edit-highlight',
        'hifi-edit-active',
        'hifi-editable',
        'hifi-editable-acf'
      );
      if (clone.getAttribute('class') === '') {
        clone.removeAttribute('class');
      }
      return clone.outerHTML;
    }

    // ACF stores date/time fields in fixed internal formats when read raw
    // (format_value=false): date_picker = "Ymd", date_time_picker =
    // "Y-m-d H:i:s", time_picker = "H:i:s". Convert to/from the value an HTML
    // input expects, falling back to the raw string if it doesn't match (so a
    // surprising format round-trips untouched rather than getting corrupted).
    var DATE_CONV = {
      date_picker: {
        input: 'date',
        toInput: function (v) {
          var m = /^(\d{4})(\d{2})(\d{2})$/.exec(v || '');
          return m ? m[1] + '-' + m[2] + '-' + m[3] : null;
        },
        fromInput: function (v) {
          var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(v || '');
          return m ? m[1] + m[2] + m[3] : v;
        },
      },
      date_time_picker: {
        input: 'datetime-local',
        toInput: function (v) {
          var m = /^(\d{4}-\d{2}-\d{2}) (\d{2}:\d{2})(:\d{2})?$/.exec(v || '');
          return m ? m[1] + 'T' + m[2] : null;
        },
        fromInput: function (v) {
          var m = /^(\d{4}-\d{2}-\d{2})T(\d{2}:\d{2})(:\d{2})?$/.exec(v || '');
          return m ? m[1] + ' ' + m[2] + (m[3] || ':00') : v;
        },
      },
      time_picker: {
        input: 'time',
        toInput: function (v) {
          var m = /^(\d{2}:\d{2})(:\d{2})?$/.exec(v || '');
          return m ? m[1] : null;
        },
        fromInput: function (v) {
          var m = /^(\d{2}:\d{2})(:\d{2})?$/.exec(v || '');
          return m ? m[1] + (m[2] || ':00') : v;
        },
      },
    };

    function isBlockDesc(desc) {
      return desc.blockPath != null && desc.blockPath !== '';
    }

    var BLOCK_LEVEL_TAGS = { P: 1, H1: 1, H2: 1, H3: 1, H4: 1, H5: 1, H6: 1, UL: 1, OL: 1, BLOCKQUOTE: 1 };

    // Parse an HTML string into { elements, hasText, allBlockLevel } so the AI
    // flow can decide between a plain in-place update and a structural edit.
    function parseFragment(html) {
      var t = document.createElement('template');
      t.innerHTML = html;
      var elements = [];
      var hasText = false;
      var allBlockLevel = true;
      Array.prototype.forEach.call(t.content.childNodes, function (n) {
        if (n.nodeType === 1) {
          elements.push(n);
          if (!BLOCK_LEVEL_TAGS[n.tagName]) allBlockLevel = false;
        } else if (n.nodeType === 3 && n.textContent.trim()) {
          hasText = true;
        }
      });
      return { elements: elements, hasText: hasText, allBlockLevel: allBlockLevel };
    }

    function mdInline(t) {
      return escapeHtml(t)
        .replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>')
        .replace(/\*([^*]+)\*/g, '<em>$1</em>')
        .replace(/`([^`]+)`/g, '<code>$1</code>');
    }

    // Minimal markdown → HTML (headings, lists, bold/italic/code, paragraphs).
    // Fallback only — the AI is instructed to return HTML, but models drift.
    function mdToHtml(md) {
      var out = [];
      var lines = String(md).split(/\r?\n/);
      var itemRe = /^\s*([-*]|\d+\.)\s+/;
      var i = 0;
      while (i < lines.length) {
        if (!lines[i].trim()) {
          i++;
          continue;
        }
        var h = /^(#{1,6})\s+(.*)$/.exec(lines[i]);
        if (h) {
          var lvl = h[1].length;
          out.push('<h' + lvl + '>' + mdInline(h[2]) + '</h' + lvl + '>');
          i++;
          continue;
        }
        if (itemRe.test(lines[i])) {
          var ordered = /^\s*\d+\./.test(lines[i]);
          var items = [];
          while (i < lines.length) {
            if (itemRe.test(lines[i])) {
              items.push('<li>' + mdInline(lines[i].replace(itemRe, '')) + '</li>');
              i++;
            } else if (!lines[i].trim() && i + 1 < lines.length && itemRe.test(lines[i + 1])) {
              i++; // blank line between list items
            } else {
              break;
            }
          }
          out.push((ordered ? '<ol>' : '<ul>') + items.join('') + (ordered ? '</ol>' : '</ul>'));
          continue;
        }
        var para = [];
        while (i < lines.length && lines[i].trim() && !/^(#{1,6})\s+/.test(lines[i]) && !itemRe.test(lines[i])) {
          para.push(lines[i].trim());
          i++;
        }
        out.push('<p>' + mdInline(para.join(' ')) + '</p>');
      }
      return out.join('\n');
    }

    // The editor contract is HTML, but models drift: strip ``` fences and, when
    // the response has no tags at all but smells like markdown, convert the
    // common subset so literal **asterisks** never land on the page.
    function normalizeAIHtml(s) {
      s = String(s == null ? '' : s)
        .replace(/^\s*```(?:html)?\s*/i, '')
        .replace(/\s*```\s*$/, '')
        .trim();
      if (/<[a-z][^>]*>/i.test(s)) return s;
      if (!/(^|\n)\s*(#{1,6}\s|\d+\.\s|[-*]\s)|\*\*/.test(s)) return s;
      return mdToHtml(s);
    }

    // Insert a line break at the caret INSIDE the editing host, by hand (no
    // execCommand, which splits the block on repeated Enters and orphans the
    // new line). Keeps exactly one tagged "filler" <br> at the very end so the
    // caret can rest on a freshly created empty line; cleanOuterHtml drops it
    // on save. Works for single and double (blank-line) breaks alike.
    function insertLineBreakAtCaret(host) {
      var sel = window.getSelection();
      if (!sel || !sel.rangeCount) return;

      var range = sel.getRangeAt(0);
      // Keep the edit scoped to this block even if the selection drifted.
      if (!host.contains(range.startContainer)) return;
      range.deleteContents();

      var br = document.createElement('br');
      range.insertNode(br);

      // Caret goes immediately after the inserted break.
      range.setStartAfter(br);
      range.collapse(true);

      // Maintain a single trailing filler so the new line is caret-addressable.
      var stale = host.querySelectorAll('br[data-hifi-filler]');
      Array.prototype.forEach.call(stale, function (b) {
        if (b.parentNode) b.parentNode.removeChild(b);
      });
      if (!br.nextSibling) {
        var filler = document.createElement('br');
        filler.setAttribute('data-hifi-filler', '1');
        br.parentNode.appendChild(filler);
      }

      sel.removeAllRanges();
      sel.addRange(range);
    }

    // Remove any live caret-filler breaks from an element (post-save cleanup).
    function stripFillers(el) {
      var fillers = el.querySelectorAll('br[data-hifi-filler]');
      Array.prototype.forEach.call(fillers, function (b) {
        if (b.parentNode) b.parentNode.removeChild(b);
      });
    }

    // A double Enter inside a paragraph means "new paragraph", not two inline
    // breaks. contenteditable cannot be trusted to split a single-<p> host
    // (the browser-made sibling escapes the tracked element and the text is
    // orphaned/lost on save), so all Enters stay inline as <br> while editing
    // and the split happens HERE, at save time: runs of 2+ <br> become
    // paragraph boundaries and the server splices real sibling
    // core/paragraph blocks (same structural lane AI edits use).
    // Input is the CLEANED outerHTML of a single <p>. Returns the multi-<p>
    // HTML string, or null when there is nothing to split.
    function splitParagraphHtml(cleanHtml) {
      var tpl = document.createElement('template');
      tpl.innerHTML = cleanHtml;
      var p = tpl.content.firstElementChild;
      if (!p || p.tagName !== 'P' || tpl.content.childElementCount !== 1) return null;

      var groups = [[]];
      var pendingBr = 0;
      Array.prototype.slice.call(p.childNodes).forEach(function (node) {
        if (node.nodeType === 1 && node.tagName === 'BR') {
          pendingBr++;
          return;
        }
        // Whitespace between consecutive <br>s doesn't interrupt the run.
        if (node.nodeType === 3 && pendingBr > 0 && !node.textContent.trim()) {
          return;
        }
        if (pendingBr >= 2) {
          groups.push([]);
        } else if (pendingBr === 1) {
          groups[groups.length - 1].push(document.createElement('br'));
        }
        pendingBr = 0;
        groups[groups.length - 1].push(node.cloneNode(true));
      });
      // Trailing <br> runs are dropped (they're caret leftovers, not content).

      var parts = [];
      groups.forEach(function (nodes) {
        var probe = document.createElement('div');
        nodes.forEach(function (n) {
          probe.appendChild(n);
        });
        // Skip groups with no real content (e.g. blank line of spaces).
        if (!(probe.textContent || '').trim() && !probe.querySelector('img')) return;
        var out = p.cloneNode(false); // same tag + attributes, no children
        while (probe.firstChild) out.appendChild(probe.firstChild);
        parts.push(out.outerHTML);
      });

      return parts.length >= 2 ? parts.join('\n') : null;
    }

    // Nearest Element for a selection boundary (text nodes report their parent).
    function nodeElement(node) {
      if (!node) return null;
      return node.nodeType === 1 ? node : node.parentElement;
    }

    // ── Edit context envelope ───────────────────────────────────────────────
    // The LLM edits one unit, but coherence edits ("flow from the previous
    // paragraph", "don't repeat the section above", "match the tone") need
    // neighbors. We send a small READ-ONLY envelope — article title + meta
    // description + the previous and next sections — never the whole article
    // (cost/latency/drift). The prompt marks it reference-only.
    function hifiSibling(el, dir) {
      var n = dir === 'prev' ? el.previousElementSibling : el.nextElementSibling;
      while (n) {
        if (n.hasAttribute && (n.hasAttribute('data-hifi-section') || n.hasAttribute('data-hifi-block-path'))) {
          return n;
        }
        n = dir === 'prev' ? n.previousElementSibling : n.nextElementSibling;
      }
      return null;
    }

    function sectionText(el, max) {
      if (!el) return '';
      var t = (el.innerText || el.textContent || '').replace(/\s+/g, ' ').trim();
      return truncate(t, max || 800);
    }

    function metaContent(name) {
      var m = document.querySelector('meta[name="' + name + '"], meta[property="' + name + '"]');
      return m ? m.getAttribute('content') || '' : '';
    }

    function articleTitle() {
      var h = document.querySelector(
        'h1.entry-title, h1.wp-block-post-title, .entry-header h1, article h1, h1'
      );
      var t = h ? h.innerText || h.textContent || '' : '';
      return (t || document.title || '').replace(/\s+/g, ' ').trim();
    }

    // Build the full text of a section, walking its editable leaves in document
    // order and marking the one(s) currently being edited so the model knows
    // which part of the section its output will replace.
    function buildSectionText(sectionEl, editedEls, max) {
      var leaves = sectionEl.querySelectorAll('[data-hifi-block-path]:not([data-hifi-section])');
      var lines = [];
      Array.prototype.forEach.call(leaves, function (leaf) {
        var txt = (leaf.innerText || leaf.textContent || '').replace(/\s+/g, ' ').trim();
        if (!txt) return;
        if (editedEls.indexOf(leaf) !== -1) {
          lines.push('[EDITING THIS BLOCK] ' + txt);
        } else {
          lines.push(txt);
        }
      });
      return truncate(lines.join('\n'), max || 1600);
    }

    // Build the read-only reference envelope around the edited unit(s):
    //   article title + meta + PREVIOUS section + CURRENT section (full, with
    //   the edited block[s] marked) + NEXT section.
    // `targets` is the array of edited elements (one for a block/selection edit,
    // many for a multi-block selection). Returns a formatted string (or '').
    function gatherEditContext(targets) {
      if (!targets || !targets.length) return '';
      var first = targets[0];
      var last = targets[targets.length - 1];
      var section = first.closest && first.closest('[data-hifi-section]');
      var anchorStart = section || first;
      var anchorEnd = (last.closest && last.closest('[data-hifi-section]')) || last;
      var parts = [];

      var title = articleTitle();
      if (title) parts.push('ARTICLE TITLE: ' + title);

      var desc = metaContent('description') || metaContent('og:description');
      if (desc) parts.push('META DESCRIPTION: ' + truncate(desc.replace(/\s+/g, ' ').trim(), 300));

      var prev = sectionText(hifiSibling(anchorStart, 'prev'));
      if (prev) parts.push('PREVIOUS SECTION:\n' + prev);

      if (section) {
        parts.push(
          'CURRENT SECTION (the block(s) marked [EDITING THIS BLOCK] are what you are rewriting — ' +
            'your output replaces ONLY those, keep the rest as continuity reference):\n' +
            buildSectionText(section, targets, 1600)
        );
      }

      var next = sectionText(hifiSibling(anchorEnd, 'next'));
      if (next) parts.push('NEXT SECTION:\n' + next);

      return parts.join('\n\n');
    }

    // Does a Range overlap an element? Uses Range.intersectsNode where available,
    // with a compareBoundaryPoints fallback for older engines.
    function rangeIntersects(range, el) {
      if (typeof range.intersectsNode === 'function') {
        return range.intersectsNode(el);
      }
      var elRange = document.createRange();
      elRange.selectNode(el);
      return (
        range.compareBoundaryPoints(Range.END_TO_START, elRange) < 0 &&
        range.compareBoundaryPoints(Range.START_TO_END, elRange) > 0
      );
    }

    function truncate(str, max) {
      str = String(str == null ? '' : str);
      return str.length > max ? str.slice(0, max - 1) + '\u2026' : str;
    }

    // Dotted block path helpers ("4.1" → parent "4", index 1; "3" → parent "", index 3).
    function pathParent(p) {
      var i = String(p).lastIndexOf('.');
      return i === -1 ? '' : String(p).slice(0, i);
    }
    function pathIndex(p) {
      var i = String(p).lastIndexOf('.');
      return parseInt(i === -1 ? p : String(p).slice(i + 1), 10);
    }

    function escapeHtml(str) {
      return String(str == null ? '' : str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
    }

    function toast(message, ok) {
      var el = document.createElement('div');
      el.className = 'ipe-toast' + (ok === false ? ' error' : '');
      el.textContent = message;
      document.body.appendChild(el);
      setTimeout(function () {
        el.classList.add('show');
      }, 10);
      setTimeout(function () {
        el.classList.remove('show');
        setTimeout(function () {
          if (el.parentNode) el.parentNode.removeChild(el);
        }, 300);
      }, 2600);
    }

    function injectStyles() {
      var css =
        '.hifi-edit-highlight{outline:2px dashed rgba(74,144,226,.7);outline-offset:3px;cursor:pointer;transition:outline-color .2s;}' +
        '.hifi-edit-highlight:hover{outline-color:#2E5C8A;outline-style:solid;background:rgba(74,144,226,.06);}' +
        '.hifi-edit-active{outline:2px solid #FF6B6B!important;outline-offset:3px;background:#fff!important;cursor:text!important;box-shadow:0 4px 16px rgba(0,0,0,.12);}' +
        '.ipe-toggle{position:fixed;top:60px;right:20px;z-index:99999;background:linear-gradient(135deg,#667eea,#764ba2);color:#fff;border:none;border-radius:50px;padding:11px 20px;font-size:14px;font-weight:600;cursor:pointer;box-shadow:0 4px 15px rgba(0,0,0,.2);}' +
        '.ipe-toggle.active{background:linear-gradient(135deg,#FF6B6B,#EE5A24);}' +
        '.ipe-fields-btn{position:fixed;top:104px;right:20px;z-index:99999;background:#fff;color:#2C3E50;border:1px solid #d0d7de;border-radius:50px;padding:9px 18px;font-size:13px;font-weight:600;cursor:pointer;box-shadow:0 3px 12px rgba(0,0,0,.15);display:none;}' +
        '.ipe-fields-btn.show{display:block;}' +
        '.ipe-tooltip{position:absolute;background:#2C3E50;color:#fff;padding:5px 9px;border-radius:6px;font-size:11px;font-weight:600;z-index:100000;pointer-events:none;white-space:nowrap;}' +
        '.ipe-menu{position:absolute;background:#fff;border-radius:10px;box-shadow:0 8px 30px rgba(0,0,0,.18);z-index:100001;padding:6px;min-width:210px;}' +
        '.ipe-menu button{display:block;width:100%;padding:11px 14px;margin:2px 0;background:transparent;border:none;border-radius:7px;text-align:left;cursor:pointer;font-size:14px;font-weight:500;color:#2C3E50;}' +
        '.ipe-menu button:hover{background:#F4F6F8;}' +
        '.ipe-modal{position:fixed;inset:0;background:rgba(0,0,0,.65);z-index:100002;display:flex;align-items:center;justify-content:center;}' +
        '.ipe-modal-card{background:#fff;border-radius:14px;padding:24px;max-width:520px;width:92%;max-height:84vh;overflow-y:auto;position:relative;}' +
        '.ipe-modal-card h3{margin:0 0 16px;font-size:18px;color:#2C3E50;}' +
        '.ipe-modal-card textarea{width:100%;min-height:110px;padding:10px;border:2px solid #ECF0F1;border-radius:8px;font:inherit;resize:vertical;box-sizing:border-box;}' +
        '.ipe-modal-actions{margin-top:16px;display:flex;gap:10px;justify-content:flex-end;}' +
        '.ipe-btn{padding:9px 18px;border:none;border-radius:6px;cursor:pointer;font-weight:600;}' +
        '.ipe-btn.primary{background:#3498DB;color:#fff;}.ipe-btn.primary:disabled{opacity:.6;cursor:default;}' +
        '.ipe-btn.secondary{background:#E7EBEF;color:#2C3E50;}' +
        '.ipe-panel{position:fixed;top:0;right:0;width:360px;max-width:92vw;height:100%;background:#fff;box-shadow:-4px 0 24px rgba(0,0,0,.18);z-index:100003;display:flex;flex-direction:column;transform:translateX(100%);transition:transform .25s ease;}' +
        '.ipe-panel.open{transform:translateX(0);}' +
        '.ipe-panel-head{display:flex;align-items:center;justify-content:space-between;padding:16px 18px;border-bottom:1px solid #ECEFF2;}' +
        '.ipe-panel-head h3{margin:0;font-size:16px;color:#2C3E50;}' +
        '.ipe-panel-body{padding:14px 18px;overflow-y:auto;flex:1;}' +
        '.ipe-field{margin-bottom:16px;}' +
        '.ipe-field label{display:block;font-size:12px;font-weight:700;color:#5b6770;margin-bottom:5px;text-transform:uppercase;letter-spacing:.03em;}' +
        '.ipe-field input[type=text],.ipe-field input[type=number],.ipe-field input[type=url],.ipe-field select,.ipe-field textarea{width:100%;padding:9px;border:1px solid #d0d7de;border-radius:7px;font:inherit;box-sizing:border-box;}' +
        '.ipe-field textarea{min-height:90px;resize:vertical;}' +
        '.ipe-field .ipe-save{margin-top:7px;}' +
        '.ipe-x{background:none;border:none;font-size:22px;cursor:pointer;color:#95A5A6;line-height:1;}' +
        '.ipe-sel-toolbar{position:absolute;display:flex;gap:5px;background:linear-gradient(135deg,#FF8A00,#FF5630);border-radius:50px;box-shadow:0 10px 30px rgba(255,86,48,.55),0 2px 10px rgba(0,0,0,.28);z-index:100001;padding:6px 7px;animation:ipeSelPop .16s ease-out;}' +
        '.ipe-sel-toolbar button{border:none;background:rgba(255,255,255,.18);border-radius:50px;padding:11px 22px;font-size:15px;font-weight:700;color:#fff;cursor:pointer;white-space:nowrap;letter-spacing:.2px;text-shadow:0 1px 2px rgba(0,0,0,.2);transition:background .15s,transform .1s;}' +
        '.ipe-sel-toolbar button:hover{background:rgba(255,255,255,.34);}' +
        '.ipe-sel-toolbar button:active{transform:scale(.96);}' +
        '@keyframes ipeSelPop{from{opacity:0;transform:translateY(5px) scale(.95);}to{opacity:1;transform:none;}}' +
        '.ipe-sel-quote{margin:0 0 12px;padding:8px 12px;border-left:3px solid #667eea;background:#F7F8FB;border-radius:0 7px 7px 0;font-size:13px;color:#5b6770;font-style:italic;}';
      var s = document.createElement('style');
      s.textContent = css;
      document.head.appendChild(s);
    }

    function HifiEditor() {
      this.active = false;
      this.tooltip = null;
      this.menu = null;
      this.modal = null;
      this.panel = null;
      this.highlighted = [];
      this.selToolbar = null;
      this.selRange = null; // cloned Range kept alive while toolbar/modal is up
      this.selTarget = null; // the single .hifi-edit-highlight unit containing it
      this.selUnits = null; // for a multi-block selection: the sibling run to replace
      this.boundDocClick = this.onDocClick.bind(this);
      this.boundKey = this.onKey.bind(this);
      this.boundSelMouseUp = this.onSelMouseUp.bind(this);
      this.boundSelKeyUp = this.onSelKeyUp.bind(this);
      this.boundSelChange = this.onSelChange.bind(this);
    }

    HifiEditor.prototype.init = function () {
      injectStyles();

      var self = this;
      this.toggleBtn = document.createElement('button');
      this.toggleBtn.className = 'ipe-toggle';
      this.toggleBtn.textContent = '\u2728 AI Editor';
      this.toggleBtn.addEventListener('click', function () {
        self.toggle();
      });
      document.body.appendChild(this.toggleBtn);

      this.fieldsBtn = document.createElement('button');
      this.fieldsBtn.className = 'ipe-fields-btn';
      this.fieldsBtn.textContent = '\u2699\ufe0f Fields';
      this.fieldsBtn.addEventListener('click', function () {
        self.openPanel();
      });
      document.body.appendChild(this.fieldsBtn);

      document.addEventListener('click', this.boundDocClick, true);
      document.addEventListener('keydown', this.boundKey);
      document.addEventListener('mouseup', this.boundSelMouseUp);
      document.addEventListener('keyup', this.boundSelKeyUp);
      document.addEventListener('selectionchange', this.boundSelChange);
    };

    HifiEditor.prototype.toggle = function () {
      this.active = !this.active;
      this.toggleBtn.classList.toggle('active', this.active);
      this.toggleBtn.textContent = this.active ? '\u{1F6AB} Exit Editor' : '\u2728 AI Editor';
      if (this.active) {
        this.activate();
      } else {
        this.deactivate();
      }
    };

    HifiEditor.prototype.activate = function () {
      var targets = this.collectTargets();
      var self = this;
      targets.forEach(function (el) {
        el.classList.add('hifi-edit-highlight');
        el._hifiEnter = function () {
          self.showTooltip(el);
        };
        el._hifiLeave = function () {
          self.hideTooltip();
        };
        el.addEventListener('mouseenter', el._hifiEnter);
        el.addEventListener('mouseleave', el._hifiLeave);
      });
      this.highlighted = targets;

      if (ACF_PANEL.length) {
        this.fieldsBtn.classList.add('show');
      }

      // No inline block targets. On ACF/CPT templates the editable content is
      // usually fields (text/number/select), so surface the Fields panel
      // directly. On classic / page-builder pages we have no safe inline target
      // and deliberately do NOT fall back to whole-body editing (it corrupts
      // filtered content) — route the user to the WordPress editor instead.
      if (!targets.length) {
        if (ACF_PANEL.length) {
          toast('Editing this page through the Fields panel.');
          this.openPanel();
        } else if (CFG.postId && CFG.canEdit) {
          toast('This page has no inline-editable blocks. Opening the WordPress editor…');
          var editUrl = CFG.siteUrl + '/wp-admin/post.php?post=' + CFG.postId + '&action=edit';
          window.open(editUrl, '_blank');
        } else {
          toast('No editable region detected on this page.', false);
        }
      }
    };

    HifiEditor.prototype.deactivate = function () {
      this.highlighted.forEach(function (el) {
        el.classList.remove('hifi-edit-highlight', 'hifi-edit-active');
        if (el._hifiEnter) el.removeEventListener('mouseenter', el._hifiEnter);
        if (el._hifiLeave) el.removeEventListener('mouseleave', el._hifiLeave);
        el._hifiEnter = el._hifiLeave = null;
      });
      this.highlighted = [];
      this.hideTooltip();
      this.hideMenu();
      this.hideModal();
      this.hideSelToolbar();
      this.selRange = null;
      this.selTarget = null;
      this.selUnits = null;
      this.fieldsBtn.classList.remove('show');
    };

    HifiEditor.prototype.collectTargets = function () {
      var seen = [];
      var push = function (el) {
        if (el && seen.indexOf(el) === -1) {
          seen.push(el);
        }
      };

      // ACF lane: auto-injected markers (preferred) + legacy data-acf-field-name.
      document.querySelectorAll('.hifi-editable[data-hifi-acf-field]').forEach(push);
      document.querySelectorAll('[data-acf-field-name]').forEach(function (el) {
        var name = el.getAttribute('data-acf-field-name');
        if (name) {
          el.setAttribute('data-hifi-acf-field', name);
          el.setAttribute('data-hifi-acf-type', ACF_TYPES[name] || 'text');
          push(el);
        }
      });

      // Body lane — per-block, at any depth. Each editable Gutenberg block
      // (paragraph/heading/list/quote) is stamped server-side with a dotted
      // data-hifi-block-path ("3" top-level, "3.1" inside a section group) and
      // saved losslessly in isolation by that path. Section containers
      // (core/group) carry data-hifi-section and are NOT leaf-edit targets —
      // they exist so inner blocks can be reached and (later) edited as a whole.
      // There is intentionally NO whole-container fallback: classic /
      // page-builder posts expose no block markers, so they yield no inline
      // body target and are routed to the WordPress editor (see activate()).
      document
        .querySelectorAll('[data-hifi-block-path]:not([data-hifi-section])')
        .forEach(push);
      return seen;
    };

    HifiEditor.prototype.descriptorFor = function (el) {
      if (el.hasAttribute('data-hifi-acf-field')) {
        var name = el.getAttribute('data-hifi-acf-field');
        return {
          targetType: 'acf_field',
          field: name,
          type: el.getAttribute('data-hifi-acf-type') || ACF_TYPES[name] || 'text',
          postId: el.getAttribute('data-hifi-post-id') || CFG.postId,
        };
      }
      if (el.hasAttribute('data-hifi-block-path')) {
        return {
          targetType: 'post_content',
          field: '',
          type: 'post_content',
          blockPath: el.getAttribute('data-hifi-block-path'),
          blockName: el.getAttribute('data-hifi-block-name') || '',
          postId: el.getAttribute('data-hifi-post-id') || CFG.postId,
        };
      }
      return { targetType: 'post_content', field: '', type: 'post_content', postId: CFG.postId };
    };

    HifiEditor.prototype.onDocClick = function (e) {
      if (!this.active) return;

      // Ignore clicks on our own UI.
      if (
        e.target.closest('.ipe-toggle, .ipe-fields-btn, .ipe-menu, .ipe-modal, .ipe-panel, .ipe-toast, .ipe-sel-toolbar')
      ) {
        return;
      }

      // While an element is being manually edited, let clicks inside it through.
      if (e.target.closest('.hifi-edit-active')) {
        return;
      }

      var el = e.target.closest('.hifi-edit-highlight');
      if (!el) {
        this.hideMenu();
        return;
      }

      // A drag-selection releases a click on the same target; the selection
      // toolbar owns that interaction — don't stack the block menu on top
      // (and keep links from navigating, same as the menu path below).
      var sel = window.getSelection();
      if (sel && !sel.isCollapsed && String(sel.toString()).trim()) {
        e.preventDefault();
        e.stopPropagation();
        this.hideMenu();
        return;
      }
      e.preventDefault();
      e.stopPropagation();
      this.showMenu(el, e);
    };

    HifiEditor.prototype.onKey = function (e) {
      if (e.key === 'Escape') {
        this.hideMenu();
        this.hideModal();
      }
    };

    HifiEditor.prototype.showMenu = function (el, event) {
      this.hideMenu();
      var self = this;
      var desc = this.descriptorFor(el);
      var menu = document.createElement('div');
      menu.className = 'ipe-menu';

      var manual = document.createElement('button');
      manual.textContent = '\u270F\uFE0F Edit manually';
      manual.addEventListener('click', function () {
        self.hideMenu();
        self.startManual(el, desc);
      });

      var ai = document.createElement('button');
      if (isBlockDesc(desc)) {
        ai.textContent =
          '\u2728 Enhance ' + (BLOCK_LABELS[desc.blockName] || 'block').toLowerCase() + ' with AI';
      } else if (desc.targetType === 'post_content') {
        ai.textContent = '\u2728 Enhance section with AI';
      } else {
        ai.textContent = '\u2728 Enhance with AI';
      }
      ai.addEventListener('click', function () {
        self.hideMenu();
        self.showAIModal(el, desc);
      });

      menu.appendChild(manual);
      menu.appendChild(ai);
      document.body.appendChild(menu);

      // Anchor to the click point (not the element's bounding box). A large
      // editable unit's rect.bottom can be far below the fold, which used to
      // drop the menu to the bottom of long articles. Clamp to the viewport so
      // the menu is always visible next to where the user actually clicked.
      var mw = menu.offsetWidth || 210;
      var mh = menu.offsetHeight || 110;
      var clickX = event && typeof event.clientX === 'number' ? event.clientX : 20;
      var clickY = event && typeof event.clientY === 'number' ? event.clientY : 20;
      var left = Math.min(clickX, window.innerWidth - mw - 12);
      var top = clickY + 8;
      if (top + mh > window.innerHeight - 8) {
        top = Math.max(8, clickY - mh - 8);
      }
      menu.style.left = Math.max(8, left) + window.scrollX + 'px';
      menu.style.top = top + window.scrollY + 'px';
      this.menu = menu;
    };

    HifiEditor.prototype.hideMenu = function () {
      if (this.menu && this.menu.parentNode) this.menu.parentNode.removeChild(this.menu);
      this.menu = null;
    };

    // ── Selection lane: highlight any text inside ONE editable unit ─────────
    HifiEditor.prototype.onSelMouseUp = function (e) {
      if (!this.active) return;
      if (
        e.target &&
        e.target.closest &&
        e.target.closest('.ipe-sel-toolbar, .ipe-toggle, .ipe-fields-btn, .ipe-menu, .ipe-modal, .ipe-panel')
      ) {
        return;
      }
      // Defer one tick so the browser finalizes the selection first. Announce
      // unsupported selections only here (on mouse release), never on every
      // selectionchange/keystroke, so we don't spam toasts mid-drag.
      var self = this;
      setTimeout(function () {
        self.evaluateSelection(true);
      }, 0);
    };

    HifiEditor.prototype.onSelKeyUp = function (e) {
      if (!this.active) return;
      // Keyboard selections (Shift+arrow keys).
      if (e.key === 'Shift' || (e.key && e.key.indexOf('Arrow') === 0)) {
        this.evaluateSelection(false);
      }
    };

    HifiEditor.prototype.onSelChange = function () {
      // Only tear the toolbar down when its selection actually collapsed
      // (mousedown on the toolbar itself preventDefaults, so it survives).
      if (!this.selToolbar) return;
      var sel = window.getSelection();
      if (!sel || sel.isCollapsed) {
        this.hideSelToolbar();
      }
    };

    HifiEditor.prototype.evaluateSelection = function (announce) {
      this.hideSelToolbar();
      this.selUnits = null;
      this.selTarget = null;
      this.selRange = null;

      var sel = window.getSelection();
      if (!sel || !sel.rangeCount || sel.isCollapsed) return;
      if (String(sel.toString()).trim().length < 3) return; // ignore micro-drags

      var range = sel.getRangeAt(0);
      var startEl = nodeElement(range.startContainer);
      var endEl = nodeElement(range.endContainer);
      if (!startEl || !endEl) return;

      var startUnit = startEl.closest('.hifi-edit-highlight');
      var endUnit = endEl.closest('.hifi-edit-highlight');

      // SINGLE-UNIT selection (one block or one ACF field): splice the AI
      // result into the exact range, save that one unit.
      if (startUnit && startUnit === endUnit) {
        if (startUnit.classList.contains('hifi-edit-active')) return;
        this.selRange = range.cloneRange();
        this.selTarget = startUnit;
        this.showSelToolbar(range, null);
        return;
      }

      // MULTI-BLOCK selection: every highlighted block the range touches must
      // be a body block (has a dotted path, not a section), all SIBLINGS under
      // the same parent, and form a CONTIGUOUS run (no non-editable gap we'd
      // clobber). Then we replace that whole run in one range edit.
      var hits = [];
      for (var i = 0; i < this.highlighted.length; i++) {
        var el = this.highlighted[i];
        if (
          el.hasAttribute('data-hifi-block-path') &&
          !el.hasAttribute('data-hifi-section') &&
          !el.classList.contains('hifi-edit-active') &&
          rangeIntersects(range, el)
        ) {
          hits.push(el);
        }
      }
      if (hits.length < 2) return;

      // Cross-section: the selected blocks live under different parents (e.g.
      // the selection runs from one numbered core/group section into the next).
      // A clean range edit only works within one parent, so tell the user
      // instead of failing silently.
      var parent = pathParent(hits[0].getAttribute('data-hifi-block-path'));
      for (var j = 0; j < hits.length; j++) {
        if (pathParent(hits[j].getAttribute('data-hifi-block-path')) !== parent) {
          if (announce) {
            toast('That selection spans multiple sections. Select within one section at a time.', false);
          }
          return;
        }
      }
      hits.sort(function (a, b) {
        return pathIndex(a.getAttribute('data-hifi-block-path')) - pathIndex(b.getAttribute('data-hifi-block-path'));
      });
      var minIdx = pathIndex(hits[0].getAttribute('data-hifi-block-path'));
      var maxIdx = pathIndex(hits[hits.length - 1].getAttribute('data-hifi-block-path'));
      if (maxIdx - minIdx + 1 !== hits.length) {
        // A non-editable block (image, embed, table, …) sits between the
        // selected ones; replacing the run would clobber it.
        if (announce) {
          toast('That selection includes content we can’t edit inline. Try a smaller selection.', false);
        }
        return;
      }

      this.selRange = range.cloneRange();
      this.selUnits = hits;
      this.showSelToolbar(range, hits);
    };

    HifiEditor.prototype.showSelToolbar = function (range, units) {
      var self = this;
      var multi = units && units.length > 1;
      var bar = document.createElement('div');
      bar.className = 'ipe-sel-toolbar';

      // Keep the selection alive when the toolbar is clicked: without this the
      // mousedown collapses the selection before the click handler runs.
      bar.addEventListener('mousedown', function (e) {
        e.preventDefault();
      });

      // Manual edit only makes sense for a single block (contenteditable can't
      // span sibling blocks cleanly). Multi-block selections are AI-only.
      if (!multi) {
        var manual = document.createElement('button');
        manual.textContent = '\u270F\uFE0F Edit';
        manual.addEventListener('click', function () {
          var target = self.selTarget;
          var keep = self.selRange;
          self.hideSelToolbar();
          if (target) self.startManualAtRange(target, keep);
        });
        bar.appendChild(manual);
      }

      var ai = document.createElement('button');
      ai.textContent = multi ? '\u2728 AI edit ' + units.length + ' blocks' : '\u2728 AI edit';
      ai.addEventListener('click', function () {
        var keep = self.selRange;
        if (multi) {
          var keepUnits = self.selUnits;
          self.hideSelToolbar();
          if (keepUnits && keep) self.showSelectionAIModal(null, keep, keepUnits);
        } else {
          var target = self.selTarget;
          self.hideSelToolbar();
          if (target && keep) self.showSelectionAIModal(target, keep, null);
        }
      });

      bar.appendChild(ai);
      document.body.appendChild(bar);

      // Anchor horizontally to the selection's center, vertically just above
      // it — but always clamp fully inside the viewport so a tall multi-block
      // selection (whose top may be scrolled off-screen) can never push the
      // toolbar out of view.
      var rect = range.getBoundingClientRect();
      var bw = bar.offsetWidth || 200;
      var bh = bar.offsetHeight || 46;
      var left = rect.left + rect.width / 2 - bw / 2;
      left = Math.min(Math.max(10, left), window.innerWidth - bw - 10);
      var top = rect.top - bh - 10; // prefer hovering above the selection
      if (top < 10) top = rect.bottom + 10; // not enough room above → below
      top = Math.min(Math.max(10, top), window.innerHeight - bh - 10);
      bar.style.left = left + window.scrollX + 'px';
      bar.style.top = top + window.scrollY + 'px';
      this.selToolbar = bar;
    };

    HifiEditor.prototype.hideSelToolbar = function () {
      if (this.selToolbar && this.selToolbar.parentNode) {
        this.selToolbar.parentNode.removeChild(this.selToolbar);
      }
      this.selToolbar = null;
    };

    // Enter the EXISTING manual flow, then put the caret/selection back where
    // the user highlighted — same contenteditable, same blur-save, no new lane.
    HifiEditor.prototype.startManualAtRange = function (el, range) {
      var desc = this.descriptorFor(el);
      this.startManual(el, desc);
      if (range) {
        var sel = window.getSelection();
        sel.removeAllRanges();
        sel.addRange(range);
      }
    };

    HifiEditor.prototype.showSelectionAIModal = function (target, range, units) {
      this.hideModal();
      var self = this;
      var multi = units && units.length > 1;
      var snippet = '';
      try {
        snippet = range.toString();
      } catch (e) {
        snippet = '';
      }
      var heading = multi
        ? '\u2728 Enhance ' + units.length + ' selected blocks'
        : '\u2728 Enhance selected text';
      var modal = document.createElement('div');
      modal.className = 'ipe-modal';
      modal.innerHTML =
        '<div class="ipe-modal-card">' +
        '<button class="ipe-x" data-close>\u00D7</button>' +
        '<h3>' + heading + '</h3>' +
        '<p class="ipe-sel-quote">\u201C' + escapeHtml(truncate(snippet, 200)) + '\u201D</p>' +
        '<textarea placeholder="Describe the change (e.g. rewrite these paragraphs, reformat into a list, fix the tone)..."></textarea>' +
        '<div class="ipe-modal-actions">' +
        '<button class="ipe-btn secondary" data-close>Cancel</button>' +
        '<button class="ipe-btn primary" data-go>\u2728 Enhance</button>' +
        '</div></div>';
      document.body.appendChild(modal);
      this.modal = modal;

      var textarea = modal.querySelector('textarea');
      textarea.focus();

      modal.querySelectorAll('[data-close]').forEach(function (b) {
        b.addEventListener('click', function () {
          self.hideModal();
        });
      });
      modal.addEventListener('click', function (e) {
        if (e.target === modal) self.hideModal();
      });
      modal.querySelector('[data-go]').addEventListener('click', function () {
        var instructions = textarea.value.trim();
        if (!instructions) return;
        if (multi) {
          self.runMultiSelectionAI(units, instructions, this);
        } else {
          self.runSelectionAI(target, range, instructions, this);
        }
      });
    };

    // Multi-block selection → ONE range edit. Send the combined HTML of the
    // selected sibling blocks; the server replaces that whole run with the
    // blocks parsed from the AI's HTML response. Because every stamped path
    // after the run shifts, reload from source once the save lands.
    HifiEditor.prototype.runMultiSelectionAI = function (units, instructions, btn) {
      var self = this;
      var firstPath = units[0].getAttribute('data-hifi-block-path');
      var lastPath = units[units.length - 1].getAttribute('data-hifi-block-path');
      var postId = units[0].getAttribute('data-hifi-post-id') || CFG.postId;

      var combined = units
        .map(function (el) {
          return cleanOuterHtml(el);
        })
        .join('\n\n');

      var label = btn.textContent;
      btn.textContent = '\u{1F916} Working...';
      btn.disabled = true;

      var payload = {
        config_id: 'interactive_editor_default_config',
        variables: {
          content: combined,
          instructions: instructions,
          context: gatherEditContext(units),
          field_type: 'post_content',
          target_type: 'post_content',
          post_id: postId,
        },
        user_id: CFG.userId,
        account_id: CFG.accountId,
        stream: false,
      };
      var headers = { 'Content-Type': 'application/json' };
      if (CFG.apiKey) headers['X-HifiBots-Key'] = CFG.apiKey;
      if (CFG.siteId) headers['X-HifiBots-Site-ID'] = CFG.siteId;

      fetch(CFG.apiEndpoint, { method: 'POST', headers: headers, body: JSON.stringify(payload) })
        .then(function (r) {
          if (!r.ok) throw new Error('HTTP ' + r.status);
          return r.json();
        })
        .then(function (result) {
          if (!result || !result.success || !result.response) {
            throw new Error((result && result.error) || 'AI returned no content');
          }
          var html = normalizeAIHtml(result.response);

          var body = new FormData();
          body.append('nonce', CFG.nonce);
          body.append('action', 'hifibots_ed_save_post_content');
          body.append('post_id', postId);
          body.append('content', html);
          body.append('block_path', firstPath);
          body.append('block_path_end', lastPath);

          return fetch(CFG.ajaxUrl, { method: 'POST', body: body }).then(function (r) {
            return r.json();
          });
        })
        .then(function (saveResult) {
          if (saveResult && saveResult.success) {
            self.selUnits = null;
            self.selRange = null;
            toast('Rewrote ' + units.length + ' blocks — refreshing\u2026');
            setTimeout(function () {
              window.location.reload();
            }, 900);
          } else {
            throw new Error((saveResult && saveResult.data) || 'Save failed');
          }
        })
        .catch(function (err) {
          btn.textContent = label;
          btn.disabled = false;
          toast('Enhancement failed: ' + err.message, false);
        });
    };

    // AI-edit just the highlighted portion: send the selected fragment, splice
    // the response back into the live Range, then persist the WHOLE containing
    // unit through the normal save path (block leaf engine / ACF update_field).
    HifiEditor.prototype.runSelectionAI = function (target, range, instructions, btn) {
      var self = this;
      var desc = this.descriptorFor(target);
      var original = target.innerHTML;
      var label = btn.textContent;
      btn.textContent = '\u{1F916} Working...';
      btn.disabled = true;

      var holder = document.createElement('div');
      holder.appendChild(range.cloneContents());
      var selectionHtml = holder.innerHTML;

      var payload = {
        config_id: 'interactive_editor_default_config',
        variables: {
          content: selectionHtml,
          instructions: instructions,
          context: target.hasAttribute('data-hifi-block-path') ? gatherEditContext([target]) : '',
          field_type: desc.type,
          target_type: desc.targetType,
          post_id: desc.postId,
        },
        user_id: CFG.userId,
        account_id: CFG.accountId,
        stream: false,
      };
      var headers = { 'Content-Type': 'application/json' };
      if (CFG.apiKey) headers['X-HifiBots-Key'] = CFG.apiKey;
      if (CFG.siteId) headers['X-HifiBots-Site-ID'] = CFG.siteId;

      fetch(CFG.apiEndpoint, {
        method: 'POST',
        headers: headers,
        body: JSON.stringify(payload),
      })
        .then(function (r) {
          if (!r.ok) throw new Error('HTTP ' + r.status);
          return r.json();
        })
        .then(function (result) {
          if (!result || !result.success || !result.response) {
            throw new Error((result && result.error) || 'AI returned no content');
          }
          var html = normalizeAIHtml(result.response);
          // The model often wraps an inline fragment in a <p>. If the user's
          // selection contained no block-level tags, unwrap so we don't nest
          // a paragraph inside a paragraph.
          if (!/<(p|h[1-6]|ul|ol|li|blockquote|div)[\s>]/i.test(selectionHtml)) {
            var m = /^\s*<p[^>]*>([\s\S]*?)<\/p>\s*$/i.exec(html);
            if (m) html = m[1];
          }

          range.deleteContents();
          range.insertNode(range.createContextualFragment(html));
          target.normalize();
          var ws = window.getSelection();
          if (ws) ws.removeAllRanges();

          self.hideModal();
          self.selRange = null;
          self.selTarget = null;

          var content;
          if (isBlockDesc(desc)) {
            content = cleanOuterHtml(target);
          } else {
            content = RICH_TYPES[desc.type] ? target.innerHTML : target.textContent;
          }
          return self.save(desc, content).then(function (ok) {
            if (!ok) target.innerHTML = original;
          });
        })
        .catch(function (err) {
          target.innerHTML = original;
          btn.textContent = label;
          btn.disabled = false;
          toast('Enhancement failed: ' + err.message, false);
        });
    };

    HifiEditor.prototype.startManual = function (el, desc) {
      var self = this;
      el.classList.add('hifi-edit-active');
      el.setAttribute('contenteditable', 'true');
      el.focus();

      // Keep Enter as an IN-BLOCK line break. When the editing host is a single
      // block element (a <p>/<h2>/…), the browser's default Enter — and even
      // execCommand on a second press — splits the host or spawns a sibling
      // node OUTSIDE the element we track, so the new line is orphaned and lost
      // on save. We insert the <br> MANUALLY via the Range: a node inserted
      // this way can never escape the block, so single AND double breaks stay
      // contained. (To split into a NEW block, use ✨ AI "break into separate
      // paragraphs", which routes structurally.)
      var onKeyDown = function (e) {
        if (e.key !== 'Enter') return;
        e.preventDefault();
        insertLineBreakAtCaret(el);
      };
      el.addEventListener('keydown', onKeyDown);

      // Belt-and-braces: some input paths (mobile/virtual keyboards, IME)
      // deliver Enter as a beforeinput without a usable keydown key. If the
      // browser is about to split/break natively, take over the same way.
      // (When keydown already preventDefault-ed, no beforeinput fires, so
      // this never double-inserts.)
      var onBeforeInput = function (e) {
        if (e.inputType === 'insertParagraph' || e.inputType === 'insertLineBreak') {
          e.preventDefault();
          insertLineBreakAtCaret(el);
        }
      };
      el.addEventListener('beforeinput', onBeforeInput);

      var onBlur = function () {
        el.removeEventListener('blur', onBlur);
        el.removeEventListener('keydown', onKeyDown);
        el.removeEventListener('beforeinput', onBeforeInput);
        el.classList.remove('hifi-edit-active');
        var content;
        if (isBlockDesc(desc)) {
          // Strip markers first so the saved block is clean source markup.
          el.removeAttribute('contenteditable');
          content = cleanOuterHtml(el);
          // Remove leftover caret fillers from the live DOM so a no-reload
          // (plain) save doesn't leave a dangling empty line on screen.
          stripFillers(el);

          // Double Enter in a paragraph = REAL paragraph split: send the
          // server multiple <p>s so it splices proper sibling blocks, then
          // reload so the new blocks get stamped with fresh paths.
          if (desc.blockName === 'core/paragraph') {
            var split = splitParagraphHtml(content);
            if (split) {
              self.save(desc, split).then(function (ok) {
                if (ok) {
                  toast('Split into separate paragraphs \u2014 refreshing\u2026');
                  setTimeout(function () {
                    window.location.reload();
                  }, 900);
                }
              });
              return;
            }
          }
          self.save(desc, content);
          return;
        }
        el.removeAttribute('contenteditable');
        stripFillers(el);
        content = RICH_TYPES[desc.type] ? el.innerHTML : el.textContent;
        self.save(desc, content);
      };
      el.addEventListener('blur', onBlur);
    };

    HifiEditor.prototype.showAIModal = function (el, desc) {
      this.hideModal();
      var self = this;
      var modal = document.createElement('div');
      modal.className = 'ipe-modal';
      modal.innerHTML =
        '<div class="ipe-modal-card">' +
        '<button class="ipe-x" data-close>\u00D7</button>' +
        '<h3>' +
        (desc.targetType === 'post_content'
          ? '\u2728 Enhance this ' +
            (isBlockDesc(desc) ? (BLOCK_LABELS[desc.blockName] || 'block').toLowerCase() : 'section')
          : '\u2728 Enhance "' + escapeHtml(desc.field) + '"') +
        '</h3>' +
        '<textarea placeholder="Describe the change you want (e.g. make this more concise, friendlier, add a CTA)..."></textarea>' +
        '<div class="ipe-modal-actions">' +
        '<button class="ipe-btn secondary" data-close>Cancel</button>' +
        '<button class="ipe-btn primary" data-go>\u2728 Enhance</button>' +
        '</div></div>';
      document.body.appendChild(modal);
      this.modal = modal;

      var textarea = modal.querySelector('textarea');
      textarea.focus();

      modal.querySelectorAll('[data-close]').forEach(function (b) {
        b.addEventListener('click', function () {
          self.hideModal();
        });
      });
      modal.addEventListener('click', function (e) {
        if (e.target === modal) self.hideModal();
      });
      modal.querySelector('[data-go]').addEventListener('click', function () {
        var instructions = textarea.value.trim();
        if (instructions) {
          self.runAI(el, desc, instructions, this);
        }
      });
    };

    HifiEditor.prototype.hideModal = function () {
      if (this.modal && this.modal.parentNode) this.modal.parentNode.removeChild(this.modal);
      this.modal = null;
    };

    HifiEditor.prototype.runAI = function (el, desc, instructions, btn) {
      var self = this;
      var original = el.innerHTML;
      var label = btn.textContent;
      btn.textContent = '\u{1F916} Working...';
      btn.disabled = true;

      var current = RICH_TYPES[desc.type] ? el.innerHTML : el.textContent || '';
      var payload = {
        config_id: 'interactive_editor_default_config',
        variables: {
          content: current,
          instructions: instructions,
          context: isBlockDesc(desc) ? gatherEditContext([el]) : '',
          field_type: desc.type,
          target_type: desc.targetType,
          post_id: desc.postId,
        },
        user_id: CFG.userId,
        account_id: CFG.accountId,
        stream: false,
      };
      var headers = { 'Content-Type': 'application/json' };
      if (CFG.apiKey) headers['X-HifiBots-Key'] = CFG.apiKey;
      if (CFG.siteId) headers['X-HifiBots-Site-ID'] = CFG.siteId;

      fetch(CFG.apiEndpoint, {
        method: 'POST',
        headers: headers,
        body: JSON.stringify(payload),
      })
        .then(function (r) {
          if (!r.ok) throw new Error('HTTP ' + r.status);
          return r.json();
        })
        .then(function (result) {
          if (!result || !result.success || !result.response) {
            throw new Error((result && result.error) || 'AI returned no content');
          }
          var html = normalizeAIHtml(result.response);

          if (isBlockDesc(desc)) {
            var frag = parseFragment(html);
            var blockEls = frag.elements; // top-level block-level elements only

            // CASE A — exactly one block-level element of the SAME tag, and no
            // stray top-level text alongside it → plain in-place update: swap
            // the leaf's inner HTML, attrs preserved.
            if (blockEls.length === 1 && !frag.hasText && blockEls[0].tagName === el.tagName) {
              el.innerHTML = blockEls[0].innerHTML;
              self.hideModal();
              self.save(desc, cleanOuterHtml(el));
              return;
            }

            // CASE B — the response contains block-level elements (one of a
            // different type, or several) → STRUCTURAL edit. Send the RAW html;
            // the server splits it into real sibling blocks. NEVER inject
            // multiple blocks into the single <p> (that produced invalid nested
            // <p> markup). Paths shift afterward, so reload once the save lands.
            if (blockEls.length >= 1) {
              self.hideModal();
              self.save(desc, html).then(function (ok) {
                if (ok) {
                  toast('Restructured into blocks — refreshing\u2026');
                  setTimeout(function () {
                    window.location.reload();
                  }, 900);
                } else {
                  el.innerHTML = original;
                }
              });
              return;
            }

            // CASE C — truly inline response (a sentence/phrase, no block tags)
            // → keep the block's own tag, swap its inside.
            el.innerHTML = html;
            self.hideModal();
            self.save(desc, cleanOuterHtml(el));
            return;
          }

          if (RICH_TYPES[desc.type]) {
            el.innerHTML = html;
          } else {
            el.textContent = result.response;
          }
          self.hideModal();
          self.save(desc, RICH_TYPES[desc.type] ? html : result.response);
        })
        .catch(function (err) {
          el.innerHTML = original;
          btn.textContent = label;
          btn.disabled = false;
          toast('Enhancement failed: ' + err.message, false);
        });
    };

    HifiEditor.prototype.save = function (desc, content) {
      var body = new FormData();
      body.append('nonce', CFG.nonce);
      if (desc.targetType === 'post_content') {
        body.append('action', 'hifibots_ed_save_post_content');
        body.append('post_id', desc.postId);
        body.append('content', content);
        if (isBlockDesc(desc)) {
          body.append('block_path', desc.blockPath);
        }
      } else {
        body.append('action', 'hifibots_ed_save_content');
        body.append('post_id', desc.postId);
        body.append('acf_field', desc.field);
        body.append('content', content);
      }
      return fetch(CFG.ajaxUrl, { method: 'POST', body: body })
        .then(function (r) {
          // A PHP fatal/500 returns an HTML error page, not JSON — surface the
          // real status instead of a confusing "Unexpected token <" JSON error.
          return r.text().then(function (text) {
            var data;
            try {
              data = JSON.parse(text);
            } catch (e) {
              throw new Error(
                'HTTP ' + r.status + ' (server returned a non-JSON response — likely a PHP error)'
              );
            }
            return data;
          });
        })
        .then(function (result) {
          if (result && result.success) {
            toast('Saved');
            return true;
          }
          throw new Error((result && result.data) || 'Save failed');
        })
        .catch(function (err) {
          toast('Save failed: ' + err.message, false);
          return false;
        });
    };

    HifiEditor.prototype.showTooltip = function (el) {
      this.hideTooltip();
      var desc = this.descriptorFor(el);
      var label;
      if (desc.targetType !== 'post_content') {
        label = desc.field + ' (' + desc.type + ')';
      } else if (isBlockDesc(desc)) {
        label = BLOCK_LABELS[desc.blockName] || 'Block';
      } else {
        label = 'Page content';
      }
      var tip = document.createElement('div');
      tip.className = 'ipe-tooltip';
      tip.textContent = label;
      document.body.appendChild(tip);
      var rect = el.getBoundingClientRect();
      tip.style.left = rect.left + window.scrollX + 'px';
      tip.style.top = rect.top + window.scrollY - 28 + 'px';
      this.tooltip = tip;
    };

    HifiEditor.prototype.hideTooltip = function () {
      if (this.tooltip && this.tooltip.parentNode) this.tooltip.parentNode.removeChild(this.tooltip);
      this.tooltip = null;
    };

    // ── Contextual Fields panel (all ACF field types) ──────────────────────
    HifiEditor.prototype.openPanel = function () {
      if (this.panel) {
        this.panel.classList.add('open');
        return;
      }
      var self = this;
      var panel = document.createElement('div');
      panel.className = 'ipe-panel';
      panel.innerHTML =
        '<div class="ipe-panel-head"><h3>Fields</h3><button class="ipe-x" data-close>\u00D7</button></div>' +
        '<div class="ipe-panel-body"></div>';
      document.body.appendChild(panel);
      this.panel = panel;

      panel.querySelector('[data-close]').addEventListener('click', function () {
        panel.classList.remove('open');
      });

      var bodyEl = panel.querySelector('.ipe-panel-body');
      ACF_PANEL.forEach(function (field) {
        var control = self.buildPanelControl(field);
        if (control) bodyEl.appendChild(control);
      });
      if (!bodyEl.children.length) {
        bodyEl.innerHTML = '<p style="color:#7a838c;">No simple ACF fields on this post.</p>';
      }

      setTimeout(function () {
        panel.classList.add('open');
      }, 10);
    };

    HifiEditor.prototype.buildPanelControl = function (field) {
      var self = this;
      var wrap = document.createElement('div');
      wrap.className = 'ipe-field';

      var lbl = document.createElement('label');
      lbl.textContent = field.label || field.name;
      wrap.appendChild(lbl);

      var input;
      var getValue;
      var type = field.type;

      if (type === 'wysiwyg' || type === 'textarea') {
        input = document.createElement('textarea');
        input.value = field.value || '';
        getValue = function () {
          return input.value;
        };
      } else if (type === 'true_false') {
        input = document.createElement('input');
        input.type = 'checkbox';
        input.checked = field.value === '1' || field.value === 'true' || field.value === 1;
        getValue = function () {
          return input.checked ? '1' : '0';
        };
      } else if ((type === 'select' || type === 'radio' || type === 'button_group') && field.choices) {
        input = document.createElement('select');
        Object.keys(field.choices).forEach(function (key) {
          var opt = document.createElement('option');
          opt.value = key;
          opt.textContent = field.choices[key];
          if (String(field.value) === String(key)) opt.selected = true;
          input.appendChild(opt);
        });
        getValue = function () {
          return input.value;
        };
      } else if (type === 'number' || type === 'range') {
        input = document.createElement('input');
        input.type = 'number';
        input.value = field.value || '';
        getValue = function () {
          return input.value;
        };
      } else if (type === 'text' || type === 'email' || type === 'url' || type === 'oembed' || type === 'password') {
        input = document.createElement('input');
        input.type = type === 'url' || type === 'oembed' ? 'url' : type === 'email' ? 'email' : 'text';
        input.value = field.value || '';
        getValue = function () {
          return input.value;
        };
      } else if (type === 'color_picker') {
        input = document.createElement('input');
        input.type = 'color';
        input.value = /^#[0-9a-fA-F]{6}$/.test(field.value || '') ? field.value : '#000000';
        getValue = function () {
          return input.value;
        };
      } else if (DATE_CONV[type]) {
        var conv = DATE_CONV[type];
        var asInput = conv.toInput(field.value || '');
        input = document.createElement('input');
        if (asInput !== null) {
          input.type = conv.input;
          input.value = asInput;
          getValue = function () {
            return conv.fromInput(input.value);
          };
        } else {
          // Unrecognized stored format — round-trip the raw string verbatim.
          input.type = 'text';
          input.value = field.value || '';
          getValue = function () {
            return input.value;
          };
        }
      } else {
        // Complex type (repeater, group, image, relationship, gallery, …) is
        // not safely editable inline. Show a read-only row so the user knows
        // the field exists and where to edit it, instead of silently hiding it.
        var note = document.createElement('p');
        note.style.cssText = 'margin:4px 0 0;font-size:12px;color:#7a838c;';
        note.textContent = 'Edit "' + (field.label || field.name) + '" (' + type + ') in the WordPress editor.';
        wrap.appendChild(note);
        return wrap;
      }

      wrap.appendChild(input);

      var save = document.createElement('button');
      save.className = 'ipe-btn primary ipe-save';
      save.textContent = 'Save';
      save.addEventListener('click', function () {
        save.disabled = true;
        save.textContent = 'Saving...';
        self
          .save({ targetType: 'acf_field', field: field.name, type: type, postId: CFG.postId }, getValue())
          .then(function () {
            save.disabled = false;
            save.textContent = 'Save';
          });
      });
      wrap.appendChild(save);

      return wrap;
    };

    var editor = new HifiEditor();
    editor.init();
    window.hifiEditor = editor;
  });
})();
