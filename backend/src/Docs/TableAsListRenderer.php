<?php

declare(strict_types=1);

namespace App\Docs;

use League\CommonMark\Extension\Table\Table;
use League\CommonMark\Extension\Table\TableCell;
use League\CommonMark\Extension\Table\TableRow;
use League\CommonMark\Extension\Table\TableSection;
use League\CommonMark\Node\Node;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;
use League\CommonMark\Util\HtmlElement;

/**
 * Rend un tableau Markdown sous forme de liste : l'affichage (ui-rich-text) n'accepte pas les tableaux.
 * Chaque ligne devient « **première colonne** — En-tête : valeur · En-tête : valeur ».
 */
final class TableAsListRenderer implements NodeRendererInterface
{
    public function render(Node $node, ChildNodeRendererInterface $childRenderer): HtmlElement
    {
        \assert($node instanceof Table);
        $headers = [];
        $items = [];
        foreach ($node->children() as $section) {
            if (!$section instanceof TableSection) {
                continue;
            }
            foreach ($section->children() as $row) {
                if (!$row instanceof TableRow) {
                    continue;
                }
                $cells = self::cells($row, $childRenderer);
                if ($section->isHead()) {
                    $headers = $cells;
                    continue;
                }
                $first = array_shift($cells) ?? '';
                $rest = [];
                foreach ($cells as $index => $value) {
                    $label = $headers[$index + 1] ?? '';
                    $rest[] = ('' !== $label ? $label.' : ' : '').$value;
                }
                $items[] = new HtmlElement('li', [], '<strong>'.$first.'</strong>'.([] !== $rest ? ' — '.implode(' · ', $rest) : ''));
            }
        }

        return new HtmlElement('ul', [], $items);
    }

    /** @return list<string> */
    private static function cells(TableRow $row, ChildNodeRendererInterface $childRenderer): array
    {
        $cells = [];
        foreach ($row->children() as $cell) {
            if ($cell instanceof TableCell) {
                $cells[] = $childRenderer->renderNodes($cell->children());
            }
        }

        return $cells;
    }
}
