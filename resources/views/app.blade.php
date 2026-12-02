<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <script>
            (function () {
                try {
                    var stored = localStorage.getItem('syntexis-theme');
                    var dark = stored ? stored === 'dark' : false;
                    document.documentElement.classList.toggle('dark', dark);
                    document.cookie = 'syntexis-theme=' + (dark ? 'dark' : 'light') + '; path=/; max-age=31536000; samesite=lax';
                } catch (e) {}
            })();
        </script>

        <title inertia>{{ config('app.name', 'Laravel') }}</title>

        <!-- Scripts -->
        @routes
        @vite(['resources/js/app.js', "resources/js/Pages/{$page['component']}.vue"])
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        @inertia
    </body>
</html>
