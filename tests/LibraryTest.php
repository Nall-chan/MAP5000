<?php

declare(strict_types=1);

include_once __DIR__ . '/stubs/Validator.php';

class LibraryTest extends TestCaseSymconValidation
{
    public function testValidateLibrary(): void
    {
        $this->validateLibrary(__DIR__ . '/..');
    }

    public function testValidateIO(): void
    {
        $this->validateModule(__DIR__ . '/../MAP5000 IO');
    }

    public function testValidateConfigurator(): void
    {
        $this->validateModule(__DIR__ . '/../MAP5000 Configurator');
    }

    public function testValidatePanel(): void
    {
        $this->validateModule(__DIR__ . '/../MAP5000 Panel');
    }

    public function testValidateArea(): void
    {
        $this->validateModule(__DIR__ . '/../MAP5000 Area');
    }

    public function testValidateInternalProgram(): void
    {
        $this->validateModule(__DIR__ . '/../MAP5000 Internal Program');
    }

    public function testValidateDevice(): void
    {
        $this->validateModule(__DIR__ . '/../MAP5000 Device');
    }

    /**
     * Instanz-Funktionen (Präfix MAP5000_) dürfen nicht mit internen PHP-Funktionen kollidieren.
     */
    public function testNoPhpFunctionCollision(): void
    {
        $Collisions = [];
        foreach (glob(__DIR__ . '/../MAP5000 */module.php') as $File) {
            preg_match_all('/public function ([A-Za-z0-9_]+)\(/', (string) file_get_contents($File), $Matches);
            foreach ($Matches[1] as $Method) {
                $Function = 'MAP5000_' . $Method;
                if (function_exists($Function) && (new ReflectionFunction($Function))->isInternal()) {
                    $Collisions[] = $Function;
                }
            }
        }
        $this->assertSame([], $Collisions);
    }

    /**
     * Keine Kernel-Konstanten, die es in der Mindestversion (9.0) nicht gibt.
     */
    public function testNoNewerKernelConstants(): void
    {
        $Forbidden = ['INSTANCE_VISUALIZATION_TYPE_', 'VARIABLE_TEMPLATE_'];
        $Found = [];
        $Files = array_merge(glob(__DIR__ . '/../MAP5000 */module.php'), glob(__DIR__ . '/../libs/MAP5000*.php'));
        foreach ($Files as $File) {
            $Source = (string) file_get_contents($File);
            // Versionserkennung per defined('…') ist erlaubt
            $Source = preg_replace("/defined\\('[A-Z_]+'\\)/", '', $Source);
            foreach ($Forbidden as $Constant) {
                if (strpos($Source, $Constant) !== false) {
                    $Found[] = basename(dirname($File)) . '/' . basename($File) . ': ' . $Constant;
                }
            }
        }
        $this->assertSame([], $Found);
    }
}
