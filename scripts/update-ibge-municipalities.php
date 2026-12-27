<?php

// Manual refresh: php scripts/update-ibge-municipalities.php
// Pass "-" to read a saved API response from stdin. Review the JSON diff before committing.
if (PHP_SAPI !== 'cli') {
    exit(1);
}

const IBGE_SOURCE = 'https://servicodados.ibge.gov.br/api/v1/localidades/municipios';

$source = ($argv[1] ?? null) === '-' ? 'php://stdin' : IBGE_SOURCE;
$bytes = file_get_contents($source, context: stream_context_create(['http' => ['timeout' => 45]]));
if ($bytes === false) {
    throw new RuntimeException('Não foi possível ler a lista de municípios.');
}

$rows = json_decode($bytes, true, flags: JSON_THROW_ON_ERROR);
// Baseline from IBGE Localidades v1, 2026-12-26. Review any reduction before changing the minimum.
if (! is_array($rows) || ! array_is_list($rows) || count($rows) < 5571) {
    throw new UnexpectedValueException('Lista de municípios incompleta.');
}

$states = [];
foreach ($rows as $row) {
    // The retired microrregiao field is null for Boa Esperança do Norte.
    $state = $row['regiao-imediata']['regiao-intermediaria']['UF'] ?? [];
    $uf = $state['sigla'] ?? null;
    $code = $state['id'] ?? null;
    $id = $row['id'] ?? null;
    $name = $row['nome'] ?? null;
    if (! is_string($uf) || ! preg_match('/^[A-Z]{2}$/D', $uf)
        || ! is_int($code) || $code < 10 || $code > 99
        || ! is_int($id) || intdiv($id, 100000) !== $code
        || ! is_string($name) || trim($name) === ''
        || ! is_string($state['nome'] ?? null) || trim($state['nome']) === '') {
        throw new UnexpectedValueException('Município ou UF inválidos.');
    }

    $states[$uf] ??= ['code' => (string) $code, 'name' => $state['nome'], 'cities' => []];
    if ($states[$uf]['code'] !== (string) $code || $states[$uf]['name'] !== $state['nome']
        || isset($states[$uf]['cities'][$id])) {
        throw new UnexpectedValueException("Código duplicado ou UF divergente para {$id}.");
    }
    $states[$uf]['cities'][$id] = $name;
}

if (count($states) !== 27 || count(array_unique(array_column($states, 'code'))) !== 27) {
    throw new UnexpectedValueException('O catálogo precisa conter as 27 UFs.');
}

$collator = new Collator('pt_BR');
uasort($states, fn ($a, $b) => $collator->compare($a['name'], $b['name']));
foreach ($states as $uf => $state) {
    if (! $collator->asort($states[$uf]['cities'], Collator::SORT_STRING)) {
        throw new RuntimeException("Não foi possível ordenar os municípios de {$uf}.");
    }
}

$json = json_encode($states, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)."\n";
$destination = dirname(__DIR__).'/resources/data/ibge-municipalities.json';
$temporary = $destination.'.'.bin2hex(random_bytes(6)).'.tmp';
try {
    if (file_put_contents($temporary, $json) !== strlen($json) || ! rename($temporary, $destination)) {
        throw new RuntimeException('Não foi possível atualizar o catálogo.');
    }
} finally {
    if (is_file($temporary)) {
        unlink($temporary);
    }
}

printf("IBGE Localidades v1 · %d UFs · %d registros · SHA-256 da fonte %s\n",
    count($states), count($rows), hash('sha256', $bytes));
