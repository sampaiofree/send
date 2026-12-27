<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Prova de etiqueta de calibração</title>
    <style>
        @page { size: {{ $width_mm }}mm {{ $height_mm }}mm; margin: 0; }
        @font-face {
            font-family: Label;
            src: url(data:font/ttf;base64,{{ base64_encode(file_get_contents(resource_path('pdf/gauge-v4/cambria-bold-subset.ttf'))) }}) format('truetype');
            font-weight: 700;
        }
        * { box-sizing: border-box; margin: 0; }
        html { font-size: {{ $size }}mm; }
        body {
            width: {{ $width_mm }}mm;
            height: {{ $height_mm }}mm;
            display: grid;
            place-items: center;
            font-family: Label, serif;
            font-weight: 700;
            text-align: center;
            color: #101010;
            background: #fff;
        }
        main {
            width: 53rem;
            height: 28rem;
            border: .22rem solid;
            border-radius: 1.15rem;
            display: grid;
            grid-template-columns: 19rem 27rem 1fr;
            grid-template-rows: 3.5rem 1fr;
            align-items: center;
        }
        header { grid-column: 1 / -1; font-size: 2.35rem; line-height: 3.3rem; letter-spacing: .2rem; border-bottom: .19rem solid; }
        figure { font-size: 2.1rem; line-height: 2.6rem; }
        figure img { width: 18rem; height: 18rem; display: block; margin: auto; }
        section { display: grid; gap: .36rem; }
        div { font-size: 1.7rem; line-height: 1.95rem; }
        strong {
            display: block;
            min-height: 3.46rem;
            white-space: pre;
            font-weight: 700;
            line-height: 3.1rem;
            border: .18rem solid;
            border-radius: .5rem;
        }
        aside { position: relative; height: 100%; }
        aside p {
            position: absolute;
            left: 50%;
            top: 50%;
            transform: translate(-50%, -50%) rotate(-90deg);
            width: 22.5rem;
            font-size: {{ mb_strlen($issuer) > 10 ? '1.8' : '2.6' }}rem;
            line-height: 1.05;
            white-space: nowrap;
        }
        aside span { display: block; }
        aside img { display: block; width: 100%; height: 5.2rem; object-fit: contain; }
    </style>
</head>
<body>
<main>
    <header>PROVA • SEM VALIDADE</header>
    <figure>
        <img src="{{ $qr }}" alt="Verificação da revisão">
        <figcaption>Revisão {{ $revision }}</figcaption>
    </figure>
    <section>
        @foreach ($fields as $field)
            <div>{{ $field['name'] }}<strong style="font-size: {{ $field['font'] }}pt">{{ $field['value'] }}</strong></div>
        @endforeach
    </section>
    <aside>
        <p>
            @if ($logo)
                <img src="data:image/png;base64,{{ $logo }}" alt="{{ $issuer }}">
            @else
                @foreach ($issuerLines as $line)
                    <span>{{ $line }}</span>
                @endforeach
            @endif
        </p>
    </aside>
</main>
</body>
</html>
