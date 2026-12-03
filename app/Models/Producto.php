<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Producto extends Model
{
    use HasFactory;

    protected $fillable = [
        'nombre',
        'descripcion',
        'unidad',
        'categoria',
        'activo',
        'existencial',
        'stock_min',
        'coding',
    ];

    protected $casts = [
        'activo' => 'boolean',
        'existencial' => 'boolean',
        'stock_min' => 'integer',
    ];

    // Renombradas para evitar conflicto con las columnas 'categoria' y 'unidad'
    public function categoriaRel()
    {
        return $this->belongsTo(Categoria::class, 'categoria');
    }

    public function unidadRel()
    {
        return $this->belongsTo(Unidad::class, 'unidad');
    }

    public function proveedores()
    {
        return $this->belongsToMany(Proveedor::class, 'producto_proveedor', 'producto', 'proveedor');
    }

    public function presentaciones()
    {
        return $this->belongsToMany(Presentacion::class, 'producto_presentacion', 'producto', 'presentacion');
    }

    public function movimientos()
    {
        return $this->hasMany(Movimiento::class, 'producto');
    }

    public function presentacionesAsignadas(): HasMany
    {
        return $this->hasMany(ProductoPresentacion::class, 'producto');
    }

    #[Scope]
    protected function filtrarCatalogo(Builder $query, array $filtros): void
    {
        $columnas = ['codigo' => 'coding', 'nombre' => 'nombre', 'descripcion' => 'descripcion'];

        foreach ($columnas as $filtro => $columna) {
            if (isset($filtros[$filtro])) {
                $query->whereRaw("lower(productos.{$columna}) like ? escape '!'", [self::patronBusqueda($filtros[$filtro])]);
            }
        }

        if (isset($filtros['q'])) {
            $patron = self::patronBusqueda($filtros['q']);
            $query->where(function (Builder $query) use ($patron, $columnas): void {
                foreach ($columnas as $columna) {
                    $query->orWhereRaw("lower(productos.{$columna}) like ? escape '!'", [$patron]);
                }
            });
        }

        $query->when(isset($filtros['categoria_id']), fn (Builder $query) => $query->where('productos.categoria', $filtros['categoria_id']))
            ->when(isset($filtros['proveedor_id']), fn (Builder $query) => $query->whereHas(
                'proveedores', fn (Builder $relacion) => $relacion->whereKey($filtros['proveedor_id']),
            ))
            ->when(isset($filtros['presentacion_id']), fn (Builder $query) => $query->whereHas(
                'presentaciones', fn (Builder $relacion) => $relacion->whereKey($filtros['presentacion_id']),
            ));
    }

    private static function patronBusqueda(string $texto): string
    {
        return '%'.strtr(mb_strtolower($texto), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
    }

    public function ultimoMovimiento(): HasOne
    {
        return $this->hasOne(Movimiento::class, 'producto')->latestOfMany();
    }
}
