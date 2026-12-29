<?php
declare(strict_types=1);

namespace App\I18n\Parser;

use Cake\I18n\Parser\PoFileParser;

/**
 * TODO
 */
class PoFileHeadersParser extends PoFileParser
{
    /**
     * TODO
     *
     * @param array $messages The messages array being collected from the file
     * @param array $item The current item being inspected
     * @return void
     */
    protected function _addMessage(array &$messages, array $item): void
    {
        if (empty($item['ids']['singular']) && !empty($item['translated'])) {
            $messages = $this->_parseHeaders($item['translated']);
        }
    }

    protected function _parseHeaders(string $headersData): array
    {
        $headers = [];

        foreach (explode('\n', $headersData) as $header) {
            $keyValue = explode(':', $header, 2);
            if (count($keyValue) == 2) {
                $headers[ $keyValue[0] ] = $keyValue[1];
            }
        }

        return $headers;
    }
}
