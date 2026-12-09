@extends('terms.layout')

@section('title', 'Termo de recebimento')

@section('client-sign', 'Cliente: '.$order->owner_snapshot['name'])
