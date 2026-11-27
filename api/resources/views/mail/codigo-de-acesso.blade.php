@extends('mail.layout')

@section('conteudo')
<p style="margin:0 0 16px;">Use este código para entrar no app e ver seus certificados:</p>
<p style="margin:0 0 24px; font-size:32px; font-weight:bold; letter-spacing:6px; color:#3C210B;">{{ $codigo }}</p>
<p style="margin:0; font-size:14px; line-height:21px; color:#6B4526;">
  O código vale por {{ $minutos }} minutos e só pode ser usado uma vez.
</p>
@endsection

@section('rodape')
Se você não pediu este código, pode ignorar este e-mail: ninguém entra sem ele.
@endsection
