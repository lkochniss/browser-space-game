"""MkDocs-Hook: macht aus Obsidian-Links [[Seite]] und [[Seite|Text]] normale Markdown-Links."""
import logging
import posixpath
import re
from urllib.parse import quote

LINK = re.compile(r"\[\[([^\[\]|#\\]+)(#[^\[\]|]*)?(?:\\?\|([^\[\]]+))?\]\]")
log = logging.getLogger("mkdocs.hooks.wikilinks")


def on_page_markdown(markdown, page, config, files):
    pages = {posixpath.splitext(posixpath.basename(f.src_uri))[0].lower(): f.src_uri for f in files.documentation_pages()}

    def replace(match):
        name, anchor, text = match.group(1).strip(), match.group(2) or "", match.group(3)
        text = (text or name).strip()
        target = pages.get(name.lower())
        if target is None:
            log.warning("%s: Seite [[%s]] fehlt", page.file.src_uri, name)
            return text
        relative = posixpath.relpath(target, posixpath.dirname(page.file.src_uri) or ".")
        slug = "#" + re.sub(r"[^\w\- ]", "", anchor[1:].lower()).strip().replace(" ", "-") if anchor else ""
        return f"[{text}]({quote(relative)}{slug})"

    return LINK.sub(replace, markdown)
