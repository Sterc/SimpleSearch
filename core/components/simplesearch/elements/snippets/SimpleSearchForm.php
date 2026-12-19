<?php
use SimpleSearch\SimpleSearch;
/**
 * Show the search form
 *
 * @var modX $modx
 * @var array $scriptProperties
 * @package simplesearch
 */
$search = new SimpleSearch($modx, $scriptProperties);

/* Setup default options. */
$scriptProperties = array_merge(
    array(
        'tpl'           => 'SearchForm',
        'method'        => 'get',
        'searchIndex'   => 'search',
        'toPlaceholder' => false,
        'ajax'          => false,
        'ajaxMinChars'  => 3,
        'ajaxDelay'     => 250,
        'ajaxResultsSelector' => '[data-simplesearch-results]',
        'offsetIndex'   => 'simplesearch_offset',
        'landing'       => $modx->resource->get('id'),
), $scriptProperties);

if (empty($scriptProperties['landing'])) {
  $scriptProperties['landing'] = $modx->resource->get('id');
}

/* If get value already exists, set it as default. */
$searchValue  = $_REQUEST[$scriptProperties['searchIndex']] ?? '';
$searchValues = explode(' ', $searchValue);

array_map(array($modx, 'sanitizeString'), $searchValues);

$searchValue  = implode(' ', $searchValues);
$placeholders = array(
    'method'      => $scriptProperties['method'],
    'landing'     => $scriptProperties['landing'],
    'searchValue' => strip_tags(htmlspecialchars($searchValue, ENT_QUOTES, 'UTF-8')),
    'searchIndex' => $scriptProperties['searchIndex'],
    'ajaxEnabled' => !empty($scriptProperties['ajax']) ? '1' : '0',
    'ajaxMinChars' => max(1, (int) $scriptProperties['ajaxMinChars']),
    'ajaxDelay' => max(0, (int) $scriptProperties['ajaxDelay']),
    'ajaxResultsSelector' => htmlspecialchars($scriptProperties['ajaxResultsSelector'], ENT_QUOTES, 'UTF-8'),
    'offsetIndex' => htmlspecialchars($scriptProperties['offsetIndex'], ENT_QUOTES, 'UTF-8'),
);

if (!empty($scriptProperties['ajax'])) {
    $modx->regClientScript($search->config['assetsUrl'] . 'web/simplesearch-ajax.js');
}

$output = $search->getChunk($scriptProperties['tpl'], $placeholders);

return $search->output($output, $scriptProperties['toPlaceholder']);
