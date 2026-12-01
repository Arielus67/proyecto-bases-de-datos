@extends('errors.plantilla')

@section('codigo', '503')
@section('titulo', 'Servicio en mantenimiento')
@section('mensaje', $mensaje ?? 'El sistema está en mantenimiento. Intenta de nuevo en unos minutos.')
