<?php

namespace App\Support;

/**
 * CSS de las plantillas PDF (dompdf). Vive aquí, no en las vistas, porque dompdf no resuelve las variables del
 * sistema de diseño «El hilo»: necesita colores literales. Mantenerlo fuera de las vistas conserva la guarda de
 * DesignTokensTest (las vistas solo hablan en tokens).
 */
class ExportStyles
{
    private const BASE = <<<'CSS'
        * { font-family: "DejaVu Sans", sans-serif; }
        body { color: #1b2430; margin: 0; }
        h1 { margin: 0 0 2px; }
        .meta { color: #5b6472; font-size: 9px; }
        table { width: 100%; border-collapse: collapse; }
        th { text-align: left; text-transform: uppercase; letter-spacing: .4px; color: #5b6472; }
        tr { page-break-inside: avoid; }
        .empty { color: #5b6472; }
        .foot { margin-top: 14px; color: #5b6472; font-size: 8.5px; }
    CSS;

    public static function listado(): string
    {
        return self::BASE.<<<'CSS'
            @page { margin: 26px 30px; }
            body { font-size: 10px; }
            h1 { font-size: 16px; }
            .filters { margin: 10px 0 4px; font-size: 9px; }
            .filters .chip { display: inline-block; border: 1px solid #c9d2dc; border-radius: 8px; padding: 2px 7px; margin-right: 5px; }
            thead { display: table-header-group; }
            th { font-size: 9px; border-bottom: 1.5px solid #9aa6b2; padding: 5px 6px; }
            td { padding: 5px 6px; border-bottom: 1px solid #e3e7ec; white-space: nowrap; }
            .empty { padding: 16px; text-align: center; }
        CSS;
    }

    public static function ficha(): string
    {
        return self::BASE.<<<'CSS'
            @page { margin: 30px 34px; }
            body { font-size: 10.5px; }
            h1 { font-size: 18px; }
            .meta { margin-bottom: 12px; }
            h2 { font-size: 12px; margin: 16px 0 5px; padding-bottom: 3px; border-bottom: 1.5px solid #9aa6b2; }
            th { font-size: 8.5px; padding: 4px 6px; border-bottom: 1px solid #c9d2dc; }
            td { padding: 4px 6px; border-bottom: 1px solid #e8ebef; vertical-align: top; }
            .id td { border: none; padding: 2px 6px; }
            .id .k { color: #5b6472; width: 150px; }
            .id .v { font-weight: bold; }
            .empty { font-style: italic; padding: 2px 6px; }
        CSS;
    }
}
