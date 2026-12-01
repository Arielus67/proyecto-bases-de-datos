@extends('errors.plantilla')

@section('codigo', '403')
@section('titulo', 'Sin permiso')
@section('mensaje', $exception?->getMessage() ?: 'Tu usuario no tiene permiso para ver esta página. Si lo necesitas, pídeselo a un administrador.')
