#!/usr/bin/env python3
"""
Aide à la migration : rend traduisibles les textes statiques des gabarits Angular (template: `...`).
  - nœuds texte purs        >Texte<            → >{{ 'Texte' | t }}<
  - attributs de libellé    label="Texte"      → [label]="'Texte' | t"
  - aria-label / title      aria-label="Texte" → [attr.aria-label]="'Texte' | t"
Ne touche ni au contenu des <code>/<pre>, ni aux textes mêlés d'interpolations ({{ }}), qui sont listés
pour un traitement manuel (paramètres nommés). Ajoute TranslatePipe aux imports du composant.
Usage : convert-templates.py fichier.ts [...]
"""
import re, sys

ATTRS = ['label', 'ariaLabel', 'hint', 'placeholder', 'caption', 'emptyText', 'eyebrow', 'heading', 'motto',
         'contentLabel', 'searchPlaceholder', 'regionLabel', 'clearLabel', 'dismissLabel', 'menuLabel', 'title']
HTML_ATTRS = ['aria-label', 'title']
LETTER = re.compile(r'[A-Za-zÀ-ÿ]')

def esc(text): return text.replace('\\', '\\\\').replace("'", "\\'")

def convert_template(tpl, manual):
    # attributs de composants (statiques uniquement)
    def attr(m):
        name, value = m.group(1), m.group(2)
        if not LETTER.search(value) or '{{' in value or value.startswith('lucide:'):
            return m.group(0)
        return f'[{name}]="\'{esc(value)}\' | t"'
    tpl = re.sub(r'(?<![\[\w.-])(' + '|'.join(ATTRS) + r')="([^"]*)"', attr, tpl)
    def html_attr(m):
        name, value = m.group(1), m.group(2)
        if not LETTER.search(value) or '{{' in value:
            return m.group(0)
        return f'[attr.{name}]="\'{esc(value)}\' | t"'
    tpl = re.sub(r'(?<![\[\w.-])(' + '|'.join(HTML_ATTRS) + r')="([^"]*)"', html_attr, tpl)

    # nœuds texte entre > et <
    out, last = [], 0
    for m in re.finditer(r'>([^<>]+)<', tpl):
        raw = m.group(1)
        before = tpl[:m.start() + 1]
        opening = re.findall(r'<(/?)(code|pre)\b', before)
        depth = sum(1 if o == '' else -1 for o, _ in opening)
        text = raw.strip()
        if depth > 0 or not text or not LETTER.search(text) or text.startswith('@') or '}' in text and '{{' not in text:
            continue
        if '{{' in text or '@' in text or '{' in text:
            manual.append(text[:100])
            continue
        lead = raw[:len(raw) - len(raw.lstrip())]
        trail = raw[len(raw.rstrip()):]
        out.append(tpl[last:m.start() + 1])
        out.append(f"{lead}{{{{ '{esc(text)}' | t }}}}{trail}")
        last = m.end() - 1
    out.append(tpl[last:])
    return ''.join(out)

for path in sys.argv[1:]:
    src = open(path, encoding='utf-8').read()
    manual = []
    def repl(m):
        return m.group(1) + convert_template(m.group(2), manual) + m.group(3)
    new = re.sub(r'(template: `)(.*?)(`,\n)', repl, src, flags=re.S)
    if new != src:
        if 'TranslatePipe' not in new:
            new = re.sub(r"(  imports: \[)", r"\1TranslatePipe, ", new, count=1)
            first_import = new.index('import ')
            new = new[:first_import] + "import { TranslatePipe } from 'icc-sdk';\n" + new[first_import:]
        open(path, 'w', encoding='utf-8').write(new)
    print(f'{path}: {"modifié" if new != src else "inchangé"}' + (''.join(f'\n    à traiter : {t}' for t in manual)))
