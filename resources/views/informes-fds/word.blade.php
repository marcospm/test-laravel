<!DOCTYPE html>
<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:w="urn:schemas-microsoft-com:office:word">
<head>
<meta charset="utf-8">
<title>{{ $doc['titulo'] }}</title>
<!--[if gte mso 9]><xml><w:WordDocument><w:View>Print</w:View></w:WordDocument></xml><![endif]-->
<style>
body { font-family: Arial, Helvetica, sans-serif; font-size: 12pt; line-height: 1.45; margin: 2cm; color: #000; }
h1 { font-size: 13pt; text-align: center; margin: 0 0 4pt; font-weight: bold; }
.subtitulo-fecha { font-size: 11pt; text-align: center; margin: 0 0 14pt; font-weight: bold; }
p { margin: 0 0 10pt; text-align: justify; }
ul { margin: 0 0 10pt 18pt; padding: 0; }
li { margin: 0 0 6pt; text-align: justify; }
</style>
</head>
<body>
<table style="width:100%;border:none;margin-bottom:14pt" cellspacing="0" cellpadding="0"><tr><td style="border:none"><img src="{{ $logo }}" width="90" alt=""></td></tr></table>
<h1>{{ $doc['titulo'] }}</h1>
@if ($doc['subtitulo'])<p class="subtitulo-fecha">{{ $doc['subtitulo'] }}</p>@endif
<p>{!! sprintf(e($doc['introTpl']), '<strong>'.e($doc['num']).'</strong>', '<strong>'.e($doc['f1']).'</strong>', '<strong>'.e($doc['f2']).'</strong>') !!}</p>
@foreach ($doc['bloques'] as $b)
<p><strong>{{ $b['cabecera'] }}</strong></p>
@if (count($b['servicios']) === 1)<p>{{ $b['servicios'][0] }}</p>@elseif ($b['servicios'])<ul>@foreach ($b['servicios'] as $s)<li>{{ $s }}</li>@endforeach</ul>@endif
@endforeach
</body>
</html>
