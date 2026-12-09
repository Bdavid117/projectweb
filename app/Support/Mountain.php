<?php

namespace App\Support;

/**
 * Geometría de «la montaña» del recorrido del estudiante (el SVG de `x-mountain`).
 *
 * La cima y la base siempre se ven; lo que hay en medio queda bajo niebla y se despeja de abajo hacia arriba según el avance real.
 * El avance NO es una línea recta: cada periodo con registro es una parada del sendero, así que un semestre sin avance es una pausa
 * y uno con salto grande es un tramo largo. Todo se calcula aquí, en el servidor, para que sin JavaScript, con «reducir movimiento»
 * o al imprimir se vea el estado final correcto; el JavaScript (`Alpine.data('mountain')`) solo lo recorre animado y termina en el
 * mismo punto.
 *
 * Las ordenadas son del lienzo del SVG (0–560 × 0–400): 0 % está en BASE_Y y 100 % en SUMMIT_Y. El sendero sube en zigzag y su ordenada
 * baja siempre (nunca retrocede), de modo que cada porcentaje cae en un único punto del camino.
 */
class Mountain
{
    public const WIDTH = 560;

    public const HEIGHT = 400;

    /**
     * Aire sobre el lienzo (el `viewBox` empieza en -SKY): quien llega a la cima levanta el gorro y lo lanza, y eso no cabe en los 62 que
     * hay de la cima al borde. Solo se corre el origen: todas las ordenadas siguen valiendo.
     */
    public const SKY = 40;

    /** Ordenada del 0 % (el campamento base) y del 100 % (la cima). */
    public const BASE_Y = 350;

    public const SUMMIT_Y = 62;

    /** La niebla termina este tanto por encima de los pies: se alcanza a ver un poco de camino por delante. */
    public const FOG_LEAD = 12;

    /** Hasta aquí (hacia arriba) llega la niebla: lo que queda por encima es la cima, que siempre se ve. */
    public const FOG_CEILING = 104;

    /** Puntos del sendero de la base a la cima: [x, y]. */
    private const TRAIL = [
        [190, 350], [330, 328], [230, 300], [340, 272], [262, 244], [352, 218], [290, 190],
        [356, 164], [314, 138], [352, 116], [324, 96], [322, 80], [312, 62],
    ];

    /**
     * La silueta de la montaña, de la base a la cima por la izquierda y de la cima a la base por la derecha: [x, y]. Es la misma que dibuja
     * `x-mountain` (una prueba las compara) y sirve para saber cuánto sitio hay a cada lado del sendero.
     */
    private const LEFT_EDGE = [[0, 350], [60, 326], [112, 290], [168, 236], [214, 190], [248, 150], [276, 112], [296, 84], [312, 62]];

    private const RIGHT_EDGE = [[312, 62], [326, 76], [344, 96], [366, 118], [392, 150], [428, 186], [470, 222], [520, 262], [560, 290]];

    /**
     * Campamentos del recorrido: la práctica y el trabajo de grado. No tienen un punto fijo en el plan, así que cada uno se instala donde
     * iba el estudiante cuando lo empezó (su avance de entonces). `label` va en la leyenda; `name`, en la frase para quien no ve el dibujo.
     */
    public const CAMPS = [
        'practica' => ['label' => 'Práctica', 'name' => 'práctica', 'current' => 'sigue en curso', 'done' => 'ya concluyó', 'closed' => 'concluida'],
        'trabajo' => ['label' => 'Trabajo de grado', 'name' => 'trabajo de grado', 'current' => 'sigue en curso', 'done' => 'ya concluyó', 'closed' => 'concluido'],
    ];

    /** Un campamento se instala entre el 3 % y el 84 %: más arriba la montaña es angosta y ahí están la bandera, la figura y la aureola. */
    public const CAMP_MIN = 3;

    public const CAMP_MAX = 84;

    /** Medidas del dibujo de un campamento (mitad del ancho, alto con su banderín) y de la figura, para que no se pisen. */
    public const CAMP_HALF = 12;

    public const CAMP_HEIGHT = 32;

    public const FIGURE_HALF = 17;

    public const FIGURE_HEIGHT = 50;

    /** Cuánto se separa un campamento del sendero (a un lado o, si no cabe, un poco más allá). */
    private const CAMP_REACH = 32;

    /** El `viewBox` del SVG, con el aire de arriba. */
    public static function viewBox(): string
    {
        return sprintf('0 %d %d %d', -self::SKY, self::WIDTH, self::HEIGHT + self::SKY);
    }

    /** Ordenada correspondiente a un porcentaje de avance (0–100): sube linealmente con el avance. */
    public static function altitude(float $percent): float
    {
        $percent = max(0.0, min(100.0, $percent));

        return self::BASE_Y - (self::BASE_Y - self::SUMMIT_Y) * $percent / 100;
    }

    /**
     * El punto del sendero a esa altura (porcentaje de avance). Como la ordenada del sendero solo desciende, hay uno solo.
     *
     * @return array{x: float, y: float}
     */
    public static function pointAt(float $percent): array
    {
        $y = self::altitude($percent);

        for ($i = 0; $i < count(self::TRAIL) - 1; $i++) {
            [$x1, $y1] = self::TRAIL[$i];
            [$x2, $y2] = self::TRAIL[$i + 1];

            if ($y <= $y1 && $y >= $y2) {
                $t = $y1 === $y2 ? 0 : ($y1 - $y) / ($y1 - $y2);

                return ['x' => round($x1 + $t * ($x2 - $x1), 1), 'y' => round($y, 1)];
            }
        }

        [$x, $yEnd] = self::TRAIL[count(self::TRAIL) - 1];

        return ['x' => (float) $x, 'y' => (float) $yEnd];
    }

    /**
     * Qué fracción (0–1) del largo del sendero se ha recorrido al llegar a ese avance. Sirve para pintar el tramo recorrido sin
     * medir el SVG: el sendero tiene curvas hacia los lados, así que no es lo mismo que el porcentaje.
     */
    public static function lengthFraction(float $percent): float
    {
        $target = self::pointAt($percent);
        $walked = 0.0;
        $total = 0.0;
        $reached = false;

        for ($i = 0; $i < count(self::TRAIL) - 1; $i++) {
            [$x1, $y1] = self::TRAIL[$i];
            [$x2, $y2] = self::TRAIL[$i + 1];
            $segment = hypot($x2 - $x1, $y2 - $y1);
            $total += $segment;

            if (! $reached && $target['y'] <= $y1 && $target['y'] >= $y2) {
                $walked += hypot($target['x'] - $x1, $target['y'] - $y1);
                $reached = true;
            } elseif (! $reached) {
                $walked += $segment;
            }
        }

        return round($walked / $total, 4);
    }

    /** Desplazamiento vertical de la niebla cuando la persona está en ese avance. */
    public static function fogY(float $percent): float
    {
        return round(self::pointAt($percent)['y'] - self::FOG_LEAD, 1);
    }

    /** El sendero como trazado de SVG. */
    public static function trailPath(): string
    {
        return 'M'.implode(' L', array_map(fn (array $p) => $p[0].' '.$p[1], self::TRAIL));
    }

    /**
     * Borde de la niebla, con lóbulos hacia abajo: su punto más bajo queda en y = 0 y se desplaza con `translate`.
     * Cada capa usa lóbulos de otro ancho para que no se vean repetidos.
     */
    public static function fogPath(int $layer = 0): string
    {
        $widths = $layer === 0 ? [58, 44, 66, 50, 60, 46, 64, 52, 48, 62, 56, 70] : [72, 52, 60, 78, 48, 66, 56, 74, 50, 64];
        $path = 'M-90 -430 H650 V-14';
        $x = 650;
        $i = 0;

        while ($x > -90) {
            $w = $widths[$i++ % count($widths)];
            $path .= sprintf(' Q%d 14 %d -14', $x - intdiv($w, 2), $x - $w);
            $x -= $w;
        }

        return $path.' Z';
    }

    /**
     * Recorte de la niebla: todo lo que queda por debajo de un borde de nubes (lóbulos hacia arriba, su punto más alto unos 10 por
     * encima de FOG_CEILING). Por encima de ese borde la cima asoma sobre las nubes y no la tapa la niebla.
     */
    public static function fogCeilingPath(): string
    {
        $widths = [64, 48, 72, 56, 60, 44, 68, 52];
        $edge = self::FOG_CEILING + 10;
        $path = sprintf('M-10 %d V%d', self::HEIGHT + 10, $edge);
        $x = -10;
        $i = 0;

        while ($x < self::WIDTH + 10) {
            $w = $widths[$i++ % count($widths)];
            $path .= sprintf(' Q%d %d %d %d', $x + intdiv($w, 2), self::FOG_CEILING - 30, $x + $w, $edge);
            $x += $w;
        }

        return $path.sprintf(' V%d Z', self::HEIGHT + 10);
    }

    /** Abscisa de una orilla de la montaña a esa ordenada (la orilla es una poligonal con la ordenada siempre en un solo sentido). */
    public static function edgeX(string $side, float $y): float
    {
        $edge = $side === 'left' ? self::LEFT_EDGE : self::RIGHT_EDGE;
        $ys = array_column($edge, 1);

        // Por debajo de la base o por encima de la cima la orilla no cambia: es el pie (x = 0 o 560) o la cima misma.
        if ($y >= max($ys)) {
            return (float) $edge[array_search(max($ys), $ys, true)][0];
        }

        if ($y <= min($ys)) {
            return (float) $edge[array_search(min($ys), $ys, true)][0];
        }

        for ($i = 0; $i < count($edge) - 1; $i++) {
            [$x1, $y1] = $edge[$i];
            [$x2, $y2] = $edge[$i + 1];

            if (($y <= $y1 && $y >= $y2) || ($y >= $y1 && $y <= $y2)) {
                return $y1 === $y2 ? (float) $x1 : $x1 + ($y - $y1) / ($y2 - $y1) * ($x2 - $x1);
            }
        }

        return (float) $edge[count($edge) - 1][0];
    }

    /** La silueta como trazado de SVG (la base se cierra por abajo): lo que dibuja la cara iluminada de la montaña. */
    public static function ridgePath(): string
    {
        $left = array_map(fn (array $p) => 'L'.$p[0].' '.$p[1], array_slice(self::LEFT_EDGE, 1));
        $right = array_map(fn (array $p) => 'L'.$p[0].' '.$p[1], array_slice(self::RIGHT_EDGE, 1));

        return 'M0 '.self::HEIGHT.' V'.self::LEFT_EDGE[0][1].' '.implode(' ', $left).' '.implode(' ', $right).' V'.self::HEIGHT.' Z';
    }

    /**
     * Instala los campamentos: cada uno a la altura que llevaba el estudiante al empezarlo (nunca por encima de donde está hoy, para que la
     * niebla no lo esconda mientras la figura no ha llegado), al lado del sendero y sin pisar a la figura ni a otro campamento. La práctica
     * prefiere el lado izquierdo y el trabajo de grado el derecho; si ahí no cabe (la montaña se angosta hacia arriba) prueba el otro lado,
     * más lejos, y por último un poco más abajo. Es solo geometría: la altura verdadera de cada uno sigue dicha en `p`.
     *
     * @param  list<array{key: string, state: string, p: int}>  $camps
     * @return list<array{key: string, label: string, status: string, state: string, p: int, x: float, y: float}>
     */
    public static function placeCamps(array $camps, int $figureP): array
    {
        $figure = self::pointAt($figureP);
        $taken = [['x' => $figure['x'], 'y' => $figure['y'], 'half' => self::FIGURE_HALF, 'height' => self::FIGURE_HEIGHT]];
        $placed = [];

        foreach (self::CAMPS as $key => $meta) {
            $camp = collect($camps)->firstWhere('key', $key);

            if ($camp === null || ! in_array($camp['state'], ['current', 'done'], true)) {
                continue;
            }

            $p = (int) max(self::CAMP_MIN, min(self::CAMP_MAX, $camp['p'], $figureP));
            $reach = self::CAMP_REACH;
            $offsets = $key === 'practica' ? [-$reach, $reach, -2 * $reach, 2 * $reach] : [$reach, -$reach, 2 * $reach, -2 * $reach];
            $spot = null;

            for ($q = $p; $q >= self::CAMP_MIN && $spot === null; $q -= 2) {
                $trail = self::pointAt($q);

                foreach ($offsets as $dx) {
                    if (self::campFits($trail['x'] + $dx, $trail['y'], $taken)) {
                        $spot = ['x' => round($trail['x'] + $dx, 1), 'y' => $trail['y']];
                        break;
                    }
                }
            }

            // Sin sitio en ningún nivel (no ocurre con esta silueta; una prueba lo recorre entero): al pie del sendero, del lado preferido.
            $spot ??= ['x' => round(self::pointAt(self::CAMP_MIN)['x'] + $offsets[0], 1), 'y' => self::pointAt(self::CAMP_MIN)['y']];

            $taken[] = ['x' => $spot['x'], 'y' => $spot['y'], 'half' => self::CAMP_HALF, 'height' => self::CAMP_HEIGHT];
            $placed[] = ['key' => $key, 'label' => $meta['label'], 'status' => $camp['state'] === 'current' ? 'en curso' : $meta['closed'], 'state' => $camp['state'], 'p' => (int) $camp['p'], 'x' => $spot['x'], 'y' => $spot['y']];
        }

        return $placed;
    }

    /** ¿Cabe un campamento con la base en (x, y)? Dentro de la silueta (arriba y abajo) y sin tocar nada de lo ya colocado. */
    private static function campFits(float $x, float $y, array $taken): bool
    {
        $half = self::CAMP_HALF;

        foreach ([$y, $y - self::CAMP_HEIGHT * 0.7] as $level) {
            if ($x - $half < self::edgeX('left', $level) + 2 || $x + $half > self::edgeX('right', $level) - 2) {
                return false;
            }
        }

        foreach ($taken as $other) {
            $apartX = abs($x - $other['x']) >= $half + $other['half'] + 2;
            $apartY = $y <= $other['y'] - $other['height'] - 2 || $y - self::CAMP_HEIGHT >= $other['y'] + 2;

            if (! $apartX && ! $apartY) {
                return false;
            }
        }

        return true;
    }

    /**
     * Modelo de la vista a partir del historial por periodo, del más antiguo al más reciente: [['period' => '2026-1', 'advance' => 58], …].
     * Un avance nulo es «desconocido» y se omite (no es 0). La posición final es la del último periodo conocido, la misma cifra que
     * dice la frase del panel; si el avance bajó (cambio de plan, recálculo) la figura baja, no se oculta con un máximo acumulado.
     *
     * Cada parada lleva su `pace` (ver pace()) y el `note` con que se cuenta: es lo que hace que cada periodo se recorra distinto.
     * `$expected` es el avance que el plan espera por periodo (100 / semestres del plan). `$camps` son los campamentos (práctica y trabajo de
     * grado) con el avance que tenía el estudiante al empezarlos; sin ningún registro no hay figura y por eso tampoco campamentos.
     *
     * @param  list<array{period: string, advance: int|float|null}>  $history
     * @param  list<array{key: string, state: string, p: int}>  $camps
     * @return array<string, mixed>
     */
    public static function build(array $history, float $expected = 10.0, array $camps = []): array
    {
        $stops = [];
        $previous = 0;

        foreach ($history as $row) {
            if (($row['advance'] ?? null) === null) {
                continue;
            }

            $p = (int) max(0, min(100, round((float) $row['advance'])));
            $point = self::pointAt($p);

            $change = $p - $previous;
            $pace = self::pace($change, $stops === [], $expected);

            $stops[] = [
                'p' => $p,
                'label' => (string) $row['period'],
                'change' => $change,
                'pace' => $pace,
                'note' => self::note($pace, $change, $p),
                'x' => $point['x'],
                'y' => $point['y'],
            ];
            $previous = $p;
        }

        $last = $stops === [] ? null : $stops[array_key_last($stops)];
        $percent = $last['p'] ?? null;
        $point = self::pointAt($percent ?? 0);
        $summit = $percent !== null && $percent >= 100;
        $camps = $percent === null ? [] : self::placeCamps($camps, $percent);

        return [
            'percent' => $percent,
            'term' => $last['label'] ?? null,
            'summit' => $summit,
            'note' => $summit ? self::SUMMIT_NOTE : (count($stops) > 1 ? $last['note'] : ''),
            'stops' => $stops,
            'point' => $point,
            'fraction' => self::lengthFraction($percent ?? 0),
            'fogY' => self::fogY($percent ?? 0),
            'trail' => self::trailPath(),
            'camps' => $camps,
            'summary' => self::summary($stops, $camps),
        ];
    }

    /**
     * Cómo se recorre un periodo, según cuánto avanzó respecto al ritmo que el plan espera por periodo (`$expected` puntos):
     *  - `rest`: no hubo avance; `setback`: el avance bajó (recálculo, cambio de plan).
     *  - `slow`: menos de la mitad de lo esperado (a pulso, paso a paso); `steady`: hasta 1,25 veces lo esperado (paso firme);
     *    `fast`: hasta 2,5 veces (buen ritmo); `leap`: más que eso (un gran salto).
     *  - `travel`: solo para el primer registro cuando ya trae mucho: es lo acumulado hasta ese periodo, no el esfuerzo de uno solo.
     * Los umbrales son una propuesta del desarrollo, no del documento de análisis.
     */
    public static function pace(int $change, bool $first, float $expected): string
    {
        if ($change === 0) {
            return 'rest';
        }

        if ($change < 0) {
            return 'setback';
        }

        if ($first && $change > 1.25 * $expected) {
            return 'travel';
        }

        return match (true) {
            $change < 0.5 * $expected => 'slow',
            $change <= 1.25 * $expected => 'steady',
            $change < 2.5 * $expected => 'fast',
            default => 'leap',
        };
    }

    /** Lo que se lee junto al dibujo al llegar a la cima: el plan de estudios completo (no dice que ya se graduó: eso es otro trámite). */
    public const SUMMIT_NOTE = '¡Cima alcanzada! Plan de estudios completo';

    /** Lo que se lee junto al dibujo mientras el periodo se recorre. */
    private static function note(string $pace, int $change, int $percent): string
    {
        $points = fn (int $n) => $n.' '.($n === 1 ? 'punto' : 'puntos');

        return match ($pace) {
            'rest' => 'Sin avance este periodo',
            'setback' => 'El avance bajó '.$points(-$change),
            'travel' => 'Lo acumulado hasta el primer registro: '.$percent.' %',
            'slow' => '+'.$points($change).', paso a paso',
            'fast' => '+'.$points($change).', buen ritmo',
            'leap' => '+'.$points($change).', un gran salto',
            default => '+'.$points($change),
        };
    }

    /** Lo que el dibujo cuenta, dicho con palabras para quien no lo ve. */
    private static function summary(array $stops, array $camps = []): string
    {
        if ($stops === []) {
            return 'Aún no hay registros académicos a su nombre: la cima del plan se ve, pero el camino todavía no.';
        }

        $last = $stops[array_key_last($stops)];
        $text = sprintf('Su avance es del %d %% del plan, según el periodo %s.', $last['p'], $last['label']);

        if (count($stops) > 1) {
            $text .= match (true) {
                $last['change'] > 0 => sprintf(' En ese periodo avanzó %d %s.', $last['change'], $last['change'] === 1 ? 'punto' : 'puntos'),
                $last['change'] < 0 => sprintf(' En ese periodo el avance bajó %d %s (por ejemplo, por un recálculo del plan).', -$last['change'], $last['change'] === -1 ? 'punto' : 'puntos'),
                default => ' En ese periodo no hubo avance.',
            };
            $text .= sprintf(' Hay %d periodos con registro.', count($stops));
        }

        foreach ($camps as $camp) {
            $meta = self::CAMPS[$camp['key']];
            $text .= sprintf(' Su %s %s; un campamento marca el %d %% del plan, lo que llevaba al empezar.', $meta['name'], $meta[$camp['state'] === 'current' ? 'current' : 'done'], $camp['p']);
        }

        if ($last['p'] >= 100) {
            $text .= ' Llegó a la cima: completó el plan de estudios.';
        }

        return $text;
    }
}
