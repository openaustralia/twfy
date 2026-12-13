<?php

namespace OpenAustralia\TWFY\NswImport;

/**
 * Reads XML the NSW API sent, quietly, and says plainly when it is not XML.
 */
class Xml {

    /**
     * The document in some XML, or in an XML file.
     *
     * @param string $source
     *   The XML itself, or the path of a file holding it.
     * @param bool $isFile
     *   Whether $source is a path.
     *
     * @throws \OpenAustralia\TWFY\NswImport\NswImportException
     *   When it is not XML.
     */
    public static function load(string $source, bool $isFile = false): \DOMDocument {
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            $loaded = $isFile ? $document->load($source, LIBXML_NONET) : $document->loadXML($source, LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        if (!$loaded) {
            throw new NswImportException($isFile ? "Could not parse $source" : 'Could not parse a NSW fragment');
        }
        return $document;
    }

}
