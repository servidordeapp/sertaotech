@extends('mail.layout')

@section('conteudo')
<p style="margin:0 0 16px;">Recebemos um pedido para trocar a senha do seu acesso ao painel de <strong>{{ $nomeMarca }}</strong>.</p>
@include('mail.botao', ['url' => $url, 'rotulo' => 'Escolher nova senha'])
<p style="margin:0; font-size:14px; line-height:21px; color:#6B4526;">
  O link vale por {{ $minutos }} minutos e só pode ser usado uma vez.
</p>
@endsection

@section('rodape')
Se você não pediu, pode ignorar este e-mail: a senha continua a mesma.
@endsection
