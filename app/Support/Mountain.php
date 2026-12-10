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

    /** Banderines de logro: mitad del ancho y alto, hasta qué avance se colocan, separación del sendero y holgura mínima con él. */
    public const FLAG_HALF = 7;

    public const FLAG_HEIGHT = 27;

    public const FLAG_MAX = 92;

    private const FLAG_REACH = 26;

    private const FLAG_CLEARANCE = 12;

    /** La luz del día por franjas de avance: [desde qué %, nombre]. Las franjas se leen en CSS por `data-sky`. */
    public const SKY_BANDS = [[0, 'alba'], [25, 'manana'], [50, 'dia'], [75, 'oro']];

    /** El sol sale (x0, y0) entre las nubes y termina (x1, y1) en lo alto del cielo. */
    public const SUN = ['x0' => 64, 'x1' => 468, 'y0' => 110, 'y1' => -4];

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

    /** ¿Cabe algo de ese tamaño con la base en (x, y)? Dentro de la silueta (arriba y abajo) y sin tocar nada de lo ya colocado. */
    private static function campFits(float $x, float $y, array $taken, int $half = self::CAMP_HALF, int $height = self::CAMP_HEIGHT): bool
    {
        foreach ([$y, $y - $height * 0.7] as $level) {
            if ($x - $half < self::edgeX('left', $level) + 2 || $x + $half > self::edgeX('right', $level) - 2) {
                return false;
            }
        }

        foreach ($taken as $other) {
            $apartX = abs($x - $other['x']) >= $half + $other['half'] + 2;
            $apartY = $y <= $other['y'] - $other['height'] - 2 || $y - $height >= $other['y'] + 2;

            if (! $apartX && ! $apartY) {
                return false;
            }
        }

        return true;
    }

    /**
     * Banderines de logro (ver Achievements): uno por logro, a la altura (avance) en que se ganó, al lado del sendero y sin pisar el sendero,
     * la figura, el campamento base ni los campamentos. Los académicos prefieren el lado derecho y los de experiencias el izquierdo (como el
     * trabajo de grado y la práctica). Nunca por encima de la figura (la niebla lo taparía) ni de FLAG_MAX. Si en su altura no cabe, baja de
     * a poco: es solo geometría, la altura verdadera de cada logro sigue dicha en `p`.
     *
     * @param  list<array{key: string, label: string, stream: string, p: int, period: string|null}>  $flags
     * @param  list<array{x: float, y: float}>  $camps  ya colocados
     * @return list<array{key: string, label: string, stream: string, p: int, period: string|null, x: float, y: float}>
     */
    public static function placeFlags(array $flags, int $figureP, array $camps = []): array
    {
        $figure = self::pointAt($figureP);
        $taken = [
            ['x' => $figure['x'], 'y' => $figure['y'], 'half' => self::FIGURE_HALF, 'height' => self::FIGURE_HEIGHT],
            ['x' => 150.0, 'y' => (float) self::BASE_Y + 3, 'half' => 16, 'height' => 26],
        ];

        foreach ($camps as $camp) {
            $taken[] = ['x' => $camp['x'], 'y' => $camp['y'], 'half' => self::CAMP_HALF, 'height' => self::CAMP_HEIGHT];
        }

        $placed = [];

        foreach ($flags as $flag) {
            $top = (int) min(self::FLAG_MAX, $figureP);
            $p = (int) max(0, min($top, $flag['p']));
            $reach = self::FLAG_REACH;
            $offsets = $flag['stream'] === 'experiencia' ? [-$reach, $reach, -2 * $reach, 2 * $reach] : [$reach, -$reach, 2 * $reach, -2 * $reach];
            $spot = null;

            // Primero a su altura y, si ahí no cabe, de a poco más abajo; solo si ni así (casi al pie), un poco más arriba, sin pasar de la figura.
            $levels = [];

            for ($q = $p; $q >= 0; $q -= 2) {
                $levels[] = $q;
            }

            for ($q = $p + 2; $q <= $top; $q += 2) {
                $levels[] = $q;
            }

            foreach ($levels as $q) {
                $trail = self::pointAt($q);

                foreach ($offsets as $dx) {
                    $x = $trail['x'] + $dx;

                    if (self::campFits($x, $trail['y'], $taken, self::FLAG_HALF, self::FLAG_HEIGHT) && self::awayFromTrail($x, $trail['y'])) {
                        $spot = ['x' => round($x, 1), 'y' => $trail['y']];
                        break 2;
                    }
                }
            }

            // Sin sitio en ningún nivel (solo con la figura casi en la base): a la izquierda del campamento base, donde no hay sendero.
            if ($spot === null) {
                $x = 123.0;

                while (! self::campFits($x, (float) self::BASE_Y, $taken, self::FLAG_HALF, self::FLAG_HEIGHT) && $x > self::FLAG_HALF) {
                    $x -= self::FLAG_HALF * 2 + 2;
                }

                $spot = ['x' => $x, 'y' => (float) self::BASE_Y];
            }

            $taken[] = ['x' => $spot['x'], 'y' => $spot['y'], 'half' => self::FLAG_HALF, 'height' => self::FLAG_HEIGHT];
            $placed[] = $flag + ['x' => $spot['x'], 'y' => $spot['y']];
        }

        return $placed;
    }

    /** ¿El pie y la mitad del asta de un banderín en (x, y) quedan lejos de todo tramo del sendero (y de sus paradas)? */
    private static function awayFromTrail(float $x, float $y): bool
    {
        foreach ([[$x, $y], [$x, $y - self::FLAG_HEIGHT / 2], [$x, $y - self::FLAG_HEIGHT]] as [$px, $py]) {
            for ($i = 0; $i < count(self::TRAIL) - 1; $i++) {
                if (self::distanceToSegment($px, $py, self::TRAIL[$i], self::TRAIL[$i + 1]) < self::FLAG_CLEARANCE) {
                    return false;
                }
            }
        }

        return true;
    }

    /** Distancia de un punto a un segmento. */
    private static function distanceToSegment(float $px, float $py, array $a, array $b): float
    {
        [$ax, $ay] = $a;
        [$bx, $by] = $b;
        $length = ($bx - $ax) ** 2 + ($by - $ay) ** 2;
        $t = $length === 0 ? 0.0 : max(0.0, min(1.0, (($px - $ax) * ($bx - $ax) + ($py - $ay) * ($by - $ay)) / $length));

        return hypot($px - ($ax + $t * ($bx - $ax)), $py - ($ay + $t * ($by - $ay)));
    }

    /**
     * La luz del día según el avance, en cuatro franjas (alba, mañana, día y oro): el cielo se aclara y entibia a medida que se sube. A
     * propósito NO termina en noche ni en ocaso, que se leerían como «se hace tarde»: la cima se alcanza a plena luz, con luz dorada. Depende
     * solo del porcentaje, nunca de cuántos periodos llevó llegar.
     */
    public static function sky(float $percent): string
    {
        $key = self::SKY_BANDS[0][1];

        foreach (self::SKY_BANDS as [$from, $name]) {
            if ($percent >= $from) {
                $key = $name;
            }
        }

        return $key;
    }

    /**
     * Dónde está el sol: sale entre las nubes de la izquierda y sube con el avance (rápido al principio, más despacio al final) hasta lo
     * más alto del cielo. Mismas fórmulas en el script (`config.sun`), que lo mueve mientras la figura sube.
     *
     * @return array{x: float, y: float}
     */
    public static function sun(float $percent): array
    {
        $t = max(0.0, min(100.0, $percent)) / 100;

        return [
            'x' => round(self::SUN['x0'] + (self::SUN['x1'] - self::SUN['x0']) * $t, 1),
            'y' => round(self::SUN['y0'] + (self::SUN['y1'] - self::SUN['y0']) * sin($t * M_PI / 2), 1),
        ];
    }

    /**
     * Modelo de la vista a partir del historial por periodo, del más antiguo al más reciente: [['period' => '2026-1', 'advance' => 58], …].
     * Un avance nulo es «desconocido» y se omite (no es 0). La posición final es la del último periodo conocido, la misma cifra que
     * dice la frase del panel; si el avance bajó (cambio de plan, recálculo) la figura baja, no se oculta con un máximo acumulado.
     *
     * Cada parada lleva su `pace` (ver pace()) y el `note` con que se cuenta: es lo que hace que cada periodo se recorra distinto. El ritmo se
     * mide contra el PROPIO paso habitual del estudiante (rhythm()), nunca contra una duración del plan: hay quien termina en diez semestres y
     * quien tarda bastantes más, y ninguno va «atrasado» por eso. `$camps` son los campamentos (práctica y trabajo de grado) con el avance que
     * tenía el estudiante al empezarlos y `$flags` sus logros (ver Achievements); sin ningún registro no hay figura y por eso tampoco ninguno.
     *
     * @param  list<array{period: string, advance: int|float|null}>  $history
     * @param  list<array{key: string, state: string, p: int}>  $camps
     * @param  list<array{key: string, label: string, stream: string, p: int, period: string|null}>  $flags
     * @return array<string, mixed>
     */
    public static function build(array $history, array $camps = [], array $flags = []): array
    {
        $habitual = self::rhythm($history);
        $stops = [];
        $previous = 0;

        foreach (self::known($history) as $row) {
            $p = $row['p'];
            $point = self::pointAt($p);

            $change = $p - $previous;
            $pace = self::pace($change, $stops === [], $habitual);

            $stops[] = [
                'p' => $p,
                'label' => $row['label'],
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
        $flags = $percent === null ? [] : self::placeFlags($flags, $percent, $camps);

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
            'flags' => $flags,
            'sky' => self::sky($percent ?? 0),
            'sun' => self::sun($percent ?? 0),
            'summary' => self::summary($stops, $camps, $flags),
        ];
    }

    /**
     * Los periodos con avance conocido, ya normalizados (entero entre 0 y 100) y con su etiqueta.
     *
     * @param  list<array{period: string, advance: int|float|null}>  $history
     * @return list<array{p: int, label: string}>
     */
    private static function known(array $history): array
    {
        $known = [];

        foreach ($history as $row) {
            if (($row['advance'] ?? null) === null) {
                continue;
            }

            $known[] = ['p' => (int) max(0, min(100, round((float) $row['advance']))), 'label' => (string) $row['period']];
        }

        return $known;
    }

    /**
     * El paso habitual del estudiante: la mediana de lo que avanzó en los periodos en que avanzó, sin contar el primer registro (es lo
     * acumulado hasta entonces, no lo de un periodo). Es la vara con que se cuenta cada periodo: se compara a la persona con su propio
     * recorrido, no con un plan de N semestres. Sin ningún periodo con avance (o con uno solo registro) no hay paso habitual: null.
     *
     * @param  list<array{period: string, advance: int|float|null}>  $history
     */
    public static function rhythm(array $history): ?float
    {
        $gains = [];
        $previous = null;

        foreach (self::known($history) as $row) {
            if ($previous !== null && $row['p'] > $previous) {
                $gains[] = $row['p'] - $previous;
            }
            $previous = $row['p'];
        }

        if ($gains === []) {
            return null;
        }

        sort($gains);
        $middle = intdiv(count($gains), 2);

        return count($gains) % 2 === 1 ? (float) $gains[$middle] : ($gains[$middle - 1] + $gains[$middle]) / 2;
    }

    /**
     * Cómo se recorre un periodo, según cuánto avanzó respecto al paso habitual de ESA persona (`$habitual`, ver rhythm()):
     *  - `rest`: no hubo avance; `setback`: el avance bajó (recálculo, cambio de plan).
     *  - `travel`: el primer registro, que ya trae lo acumulado hasta ese periodo (no el esfuerzo de uno solo).
     *  - `slow`: menos de la mitad de lo habitual (a pulso, paso a paso); `steady`: hasta 1,25 veces lo habitual (paso firme);
     *    `fast`: hasta 2,5 veces (buen ritmo); `leap`: más que eso (un gran salto). Sin paso habitual todo avance es `steady`.
     * Los umbrales son una propuesta del desarrollo, no del documento de análisis.
     */
    public static function pace(int $change, bool $first, ?float $habitual): string
    {
        if ($change === 0) {
            return 'rest';
        }

        if ($change < 0) {
            return 'setback';
        }

        if ($first) {
            return 'travel';
        }

        if ($habitual === null || $habitual <= 0) {
            return 'steady';
        }

        return match (true) {
            $change < 0.5 * $habitual => 'slow',
            $change <= 1.25 * $habitual => 'steady',
            $change < 2.5 * $habitual => 'fast',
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
    private static function summary(array $stops, array $camps = [], array $flags = []): string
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

        if ($flags !== []) {
            $text .= ' Logros en el camino: '.implode('; ', array_map(fn (array $flag) => $flag['label'].($flag['period'] ? ' ('.$flag['period'].')' : ''), $flags)).'.';
        }

        if ($last['p'] >= 100) {
            $text .= ' Llegó a la cima: completó el plan de estudios.';
        }

        return $text;
    }
}
