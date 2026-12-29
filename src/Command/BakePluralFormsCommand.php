<?php
declare(strict_types=1);

namespace App\Command;

use App\I18n\Parser\PoFileHeadersParser;
use App\I18n\PluralFormsParser;
use Bake\Command\SimpleBakeCommand;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\Core\App;
use Cake\Core\Configure;

/**
 * Command class for generating gettext plural resolver functions.
 */
class BakePluralFormsCommand extends SimpleBakeCommand
{
    const PLURAL_VARIABLE_NAME = 'n';

    protected string $_name = 'PluralForms';

    protected PoFileHeadersParser $poFileParser;

    protected PluralFormsParser $pluralFormsParser;

    public string $pathFragment = 'I18n/';

    public static function defaultName(): string {
        return 'bake plural_forms';
    }

    public function initialize(): void
    {
        parent::initialize();

        $this->poFileParser = new PoFileHeadersParser();
        $this->pluralFormsParser = new PluralFormsParser();
        $this->force = true;
    }

    protected function validatePHPExpr(string $phpExpr, string $pluralForms)
    {
        $parser = (new \PhpParser\ParserFactory())->createForNewestSupportedVersion();
        try {
            $parser->parse("<?php $phpExpr;");
        } catch (\PhpParser\Error $e) {
            throw new \RuntimeException("Cannot convert Plural-Forms '$pluralForms' into valid PHP code");
        }
    }

    public function parsePoFilePluralFormula(string $poFilePath): string
    {
        $headers = $this->poFileParser->parse($poFilePath);
        if (!isset($headers['Plural-Forms'])) {
            # TODO display error
            die("error\n");
        }
        $pluralForms = $headers['Plural-Forms'];
        $formula = $this->pluralFormsParser->parse($pluralForms);
        $phpExpr = $this->pluralFormsParser->formulaAsPHPExpr($formula, self::PLURAL_VARIABLE_NAME);
        $this->validatePHPExpr($phpExpr, $pluralForms);
        return $phpExpr;
    }

    public function parsePoFiles(string $localePath): array
    {
        $pluralFormulas = [];

        $dh = opendir($localePath);
        if (!$dh) {
            # TODO display error
            die("error\n");
        }
        while (false !== ($file = readdir($dh))) {
            $poFile = $localePath . DS . $file;
            if (is_file($poFile) && str_ends_with($poFile, '.po')) {
                $pluralFormulas[] = $this->parsePoFilePluralFormula($poFile);
            }
        }
        closedir($dh);

        return array_unique($pluralFormulas);
    }

    protected function getPluralFormulas(string $localesPath): array
    {
        $pluralForms = [];

        $dh = opendir($localesPath);
        if (!$dh) {
            # TODO display error
            return static::CODE_ERROR;
        }
        while (false !== ($dir = readdir($dh))) {
            if ($dir == '.' || $dir == '..') {
                continue;
            }
            $localePath = $localesPath . $dir;
            if (is_dir($localePath)) {
                $locale = $dir;
                $pluralFormulas = $this->parsePoFiles($localePath);
                if (count($pluralFormulas) > 1) {
                    # TODO display error
                    die("error\n");
                }
                if (isset($pluralForms[$locale]) && $pluralForms[$locale] != $pluralFormulas[0]) {
                    # TODO display error
                    die("error\n");
                }
                if (count($pluralFormulas) != 0) {
                    $pluralForms[$locale] = $pluralFormulas[0];
                }
            }
        }
        closedir($dh);

        ksort($pluralForms);

        return $pluralForms;
    }

    public function fileName(string $name): string {
        return $name . '.php';
    }

    public function template(): string {
        return 'I18n/plural_forms';
    }

    public function templateData(Arguments $arguments): array
    {
        $localesPath = App::path('locales')[0];

        return parent::templateData($arguments) + [
            'cmd' => 'cake ' . static::defaultName(),
            'plurals' => $this->getPluralFormulas($localesPath),
            'n' => self::PLURAL_VARIABLE_NAME,
        ];
    }

    /**
     * Execute the command.
     *
     * @param \Cake\Console\Arguments $args The command arguments.
     * @param \Cake\Console\ConsoleIo $io The console io
     * @return int|null The exit code or null for success
     */
    public function execute(Arguments $args, ConsoleIo $io): ?int
    {
        $this->bake('PluralForms', $args, $io);

        return static::CODE_SUCCESS;
    }

    protected function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser;
    }

    public static function getDescription(): string
    {
        return 'Generate the plural forms class file by analyzing .po files.';
    }

    public function name(): string {
        return 'plural_forms';
    }
}
