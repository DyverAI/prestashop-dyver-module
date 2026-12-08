<?php

// PrestaShop's rules, except trailing commas in parameter and argument lists (PHP 8.0 syntax, and a
// PrestaShop 8 shop may run PHP 7.4) and the blank line after <?php, which the Addons validator rejects.
$config = new class extends PrestaShop\CodingStandards\CsFixer\Config {
    public function getRules(): array
    {
        return array_merge(parent::getRules(), [
            'trailing_comma_in_multiline' => ['elements' => ['arrays']],
            'blank_line_after_opening_tag' => false,
        ]);
    }
};

/** @var Symfony\Component\Finder\Finder $finder */
$finder = $config->setUsingCache(true)->getFinder();
$finder->in(__DIR__)->exclude('vendor');

return $config;
