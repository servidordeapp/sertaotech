@extends('mail.layout')

@section('conteudo')
<p style="margin:0 0 16px;">Olá, {{ $nome }}! Você foi convidado para o painel de <strong>{{ $nomeMarca }}</strong>.</p>
@include('mail.botao', ['url' => $url, 'rotulo' => 'Criar minha senha'])
<p style="margin:0; font-size:14px; line-height:21px; color:#6B4526;">
  O link vale por {{ $dias }} dias e só pode ser usado uma vez.
</p>
@endsection

@section('rodape')
Se você não esperava este convite, pode ignorar este e-mail: ninguém entra sem a senha.
@endsection
