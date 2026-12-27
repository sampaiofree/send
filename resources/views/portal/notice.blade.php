<!doctype html>
<html lang="pt-BR">
<body>
@php([$before, $after] = explode($url, $body, 2))
<p>{!! nl2br(e($before)) !!}<a href="{{ $url }}">Acessar portal</a>{!! nl2br(e($after)) !!}</p>
</body>
</html>
