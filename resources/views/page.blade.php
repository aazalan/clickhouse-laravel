<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
</head>
<body>
    <nav aria-label="Страницы">
        <a href="{{ url('/') }}">Главная</a>
        <a href="{{ url('/docs') }}">Документация</a>
        <a href="{{ url('/docs/getting-started') }}">Быстрый старт</a>
        <a href="{{ url('/pricing') }}">Тарифы</a>
        <a href="{{ url('/blog') }}">Блог</a>
    </nav>

    <main>
        <h1>{{ $title }}</h1>
    </main>
</body>
</html>
