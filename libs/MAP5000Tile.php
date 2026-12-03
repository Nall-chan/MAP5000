<?php

declare(strict_types=1);

/**
 * Instanz-Kachel für die Kachel-Visualisierung (HTML-SDK).
 *
 * Gemeinsamer Unterbau der Kacheln dieser Library: `libs/tile/tile.html` (Gerüst), `tile.css` und `tile.js`
 * (Bausteine, übernommen aus der FritzBox-Library des Autors) sowie das Skript des Moduls (`tile.js` im
 * Modulordner). Das Modul liefert seine Daten über `GetTileData()`; die Kachel erhält sie beim Aufbau
 * eingebettet und danach per `UpdateVisualizationValue` (`PushTile()`). Gezeichnet wird in der Visu erst nach
 * dem Nachladen (`TileReload`), damit `translateHTML` der Visu nicht die Daten übersetzt.
 *
 * @package       MAP5000
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2026 Michael Tröger
 * @license       Custom NC-SA (siehe LICENSE)
 * @version       2.0
 */
trait MAP5000Tile
{
    /** Visualisierungstypen als eigene Konstanten; die Kernel-Konstante für Vollbild gibt es erst ab 9.1. */
    private const VisualizationTypeHTML = 1;
    private const VisualizationTypeHTMLFullscreen = 2;

    /** Aktion der Kachel: Daten nachladen. */
    private const TileActionReload = 'TileReload';

    /** Wert von VariableCustomAction, wenn der Nutzer die Aktion abgeschaltet hat. */
    private const TileActionDisabled = 1;

    /**
     * Flags für JSON, das in eine Script-Umgebung der Kachel eingebettet wird.
     */
    private static int $TileJsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

    /**
     * Texte der gemeinsamen Bausteine (tile.js).
     *
     * @var string[]
     */
    private static array $TileCoreTexts = ['Entries', 'All', 'Cancel', 'OK', 'Show chart', 'Link copied'];

    /**
     * Interne Funktion des SDK.
     * Liefert die Kachel mit den aktuellen Daten.
     */
    public function GetVisualizationTile(): string
    {
        $Config = [
            'instance' => $this->InstanceID,
            'texts'    => $this->GetTileTexts(),
            'data'     => $this->GetTileData()
        ];
        $Dir = __DIR__ . '/tile/';
        return strtr((string) file_get_contents($Dir . 'tile.html'), [
            '/*CONFIG*/null' => json_encode($Config, self::$TileJsonFlags),
            '/*STYLE*/'      => (string) file_get_contents($Dir . 'tile.css'),
            '/*CORE*/'       => (string) file_get_contents($Dir . 'tile.js'),
            '/*MODULE*/'     => (string) file_get_contents($this->GetTileScriptFile())
        ]);
    }

    /**
     * Daten des Moduls für die Kachel.
     */
    abstract protected function GetTileData(): array;

    /**
     * Englische Texte des Modulskripts (Schlüssel für translate() der Kachel, Rückfall ohne Visu).
     *
     * @return string[]
     */
    abstract protected function GetTileTextKeys(): array;

    /**
     * Meldet die Instanz als Kachel an (ab 9.1 auch maximiert). Ob die Kachel oder die Liste der Variablen
     * erscheint, stellt der Nutzer je Kachel in der Visualisierung ein.
     */
    protected function RegisterTile(): void
    {
        $this->SetVisualizationType(defined('INSTANCE_VISUALIZATION_TYPE_HTML_FULLSCREEN') ? self::VisualizationTypeHTMLFullscreen : self::VisualizationTypeHTML);
    }

    /**
     * Sendet die aktuellen Daten an die Kachel.
     */
    protected function PushTile(): void
    {
        $this->UpdateVisualizationValue(json_encode(['type' => 'state', 'data' => $this->GetTileData()], self::$TileJsonFlags));
    }

    /**
     * Zeigt einen Hinweis in der Kachel, z. B. wenn eine Voraussetzung für eine Aktion fehlt.
     *
     * @param string $Text Übersetzter Text.
     */
    protected function PushTileNotice(string $Text): void
    {
        $this->UpdateVisualizationValue(json_encode(['type' => 'notice', 'text' => $Text], self::$TileJsonFlags));
    }

    /**
     * Bedienaktionen, die alle Kacheln kennen.
     *
     * @return bool true, wenn die Aktion zur Kachel gehörte.
     */
    protected function ProcessTileAction(string $Ident, mixed $Value): bool
    {
        if ($Ident == self::TileActionReload) {
            $this->PushTile();
            return true;
        }
        return false;
    }

    /**
     * Beschreibung einer Statusvariable für die Kachel: Wert, formatierter Wert, bedienbar und Farbe/Symbol laut Darstellung.
     *
     * @param string $Ident Ident der Statusvariable.
     * @return array|null null, wenn die Variable nicht existiert.
     */
    protected function TileVariable(string $Ident): ?array
    {
        $VariableId = @$this->GetIDForIdent($Ident);
        if (!$VariableId) {
            return null;
        }
        $Variable = IPS_GetVariable($VariableId);
        $Value = $this->GetValue($Ident);
        try {
            $Text = GetValueFormatted($VariableId);
        } catch (\Throwable $e) {
            // Darstellung ohne Formatierung (z. B. in den Stubs): Rohwert zeigen
            $Text = is_scalar($Value) ? (string) $Value : json_encode($Value);
        }
        $Result = [
            'id'     => $VariableId,
            'ident'  => $Ident,
            'name'   => IPS_GetName($VariableId),
            'value'  => $Value,
            'text'   => $Text,
            'action' => $this->TileVariableHasAction($VariableId, $Variable),
            'color'  => -1,
            'icon'   => ''
        ];
        $Presentation = $this->GetEffectivePresentation($Variable);
        if (is_bool($Value) && !isset($Presentation['OPTIONS'])) {
            // Schalter: Leuchtfarbe und Symbol je Zustand
            if ($Value && isset($Presentation['GLOW_COLOR'])) {
                $Result['color'] = (int) $Presentation['GLOW_COLOR'];
            }
            $Result['icon'] = (string) ($Value ? ($Presentation['ICON_TRUE'] ?? '') : (!empty($Presentation['USE_ICON_FALSE']) ? ($Presentation['ICON_FALSE'] ?? '') : ($Presentation['ICON_TRUE'] ?? '')));
        } elseif (isset($Presentation['OPTIONS'])) {
            // Aufzählung oder Wertanzeige mit Optionen: Farbe und Symbol des aktuellen Wertes, alle Optionen für Auswahlschalter
            $Options = is_string($Presentation['OPTIONS']) ? json_decode($Presentation['OPTIONS'], true) : $Presentation['OPTIONS'];
            $Result['options'] = [];
            foreach (is_array($Options) ? $Options : [] as $Option) {
                $Result['options'][] = [
                    'value'   => $Option['Value'] ?? null,
                    'caption' => (string) ($Option['Caption'] ?? ''),
                    'icon'    => !empty($Option['IconActive']) ? (string) ($Option['IconValue'] ?? '') : ''
                ];
            }
            foreach (is_array($Options) ? $Options : [] as $Option) {
                if (isset($Option['Value']) && ($Option['Value'] == $Value)) {
                    if (!empty($Option['ColorActive'])) {
                        $Result['color'] = (int) ($Option['ColorValue'] ?? -1);
                    } elseif (isset($Option['Color']) && !array_key_exists('ColorActive', $Option)) {
                        $Result['color'] = (int) $Option['Color'];
                    }
                    if (!empty($Option['IconActive'])) {
                        $Result['icon'] = (string) ($Option['IconValue'] ?? '');
                    }
                    break;
                }
            }
        } elseif (!empty($Presentation['INTERVALS_ACTIVE']) && isset($Presentation['INTERVALS']) && is_numeric($Value)) {
            // Wertanzeige mit Intervallen (Aufzählung ohne Aktion): Farbe und Symbol des passenden Intervalls
            $Result['icon'] = (string) ($Presentation['ICON'] ?? '');
            $Intervals = is_string($Presentation['INTERVALS']) ? json_decode($Presentation['INTERVALS'], true) : $Presentation['INTERVALS'];
            foreach (is_array($Intervals) ? $Intervals : [] as $Interval) {
                if (($Value >= ($Interval['IntervalMinValue'] ?? PHP_INT_MIN)) && ($Value <= ($Interval['IntervalMaxValue'] ?? PHP_INT_MAX))) {
                    if (!empty($Interval['ColorActive'])) {
                        $Result['color'] = (int) ($Interval['ColorValue'] ?? -1);
                    }
                    if (!empty($Interval['IconActive'])) {
                        $Result['icon'] = (string) ($Interval['IconValue'] ?? '');
                    }
                    break;
                }
            }
        } else {
            if (isset($Presentation['COLOR'])) {
                $Result['color'] = (int) $Presentation['COLOR'];
            }
            $Result['icon'] = (string) ($Presentation['ICON'] ?? '');
        }
        return $Result;
    }

    /**
     * Pfad zum Skript des Moduls (tile.js im Ordner des Moduls).
     */
    protected function GetTileScriptFile(): string
    {
        return dirname((new \ReflectionClass($this))->getFileName()) . '/tile.js';
    }

    /**
     * Bedienbar, wenn die Variable eine Aktion hat und der Nutzer sie nicht abgeschaltet hat.
     */
    private function TileVariableHasAction(int $VariableId, array $Variable): bool
    {
        return HasAction($VariableId) && (($Variable['VariableCustomAction'] ?? 0) != self::TileActionDisabled);
    }

    /**
     * Darstellung, die gerade wirkt: eigene Darstellung des Nutzers, sonst die der Library.
     */
    private function GetEffectivePresentation(array $Variable): array
    {
        $Custom = $Variable['VariableCustomPresentation'] ?? [];
        if (is_array($Custom) && (count($Custom) > 0)) {
            return $Custom;
        }
        $Standard = $Variable['VariablePresentation'] ?? [];
        return is_array($Standard) ? $Standard : [];
    }

    /**
     * Übersetzte Texte der Kachel (Rückfall, wenn translate() der Visu fehlt).
     *
     * @return string[] Englischer Text => übersetzter Text.
     */
    private function GetTileTexts(): array
    {
        $Texts = [];
        foreach (array_merge(self::$TileCoreTexts, $this->GetTileTextKeys()) as $Text) {
            $Texts[$Text] = $this->Translate($Text);
        }
        return $Texts;
    }
}
