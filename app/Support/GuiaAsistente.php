<?php

namespace App\Support;

use App\Models\CaseFile;
use Illuminate\Support\Facades\Gate;

class GuiaAsistente
{
    public function temas(CaseFile $case): array
    {
        $temas = [
            'caja' => ['Abrir y cerrar caja', 'posSell', 'pos.index', 'Mostrador', [
                'Abre Mi turno y registra el fondo contado antes de vender.',
                'En Mostrador elige los productos, distribuye el pago y confirma el vuelto.',
                'Al finalizar, entrega el conteo por medio de pago. Consulta ventas recientes para recuperar un comprobante o solicitar una devolución.',
            ]],
            'recepcion' => ['Recibir insumos y registrar una tanda', 'kitchenWork', 'stock.index', 'Compras e inventario', [
                'Abre un pedido autorizado y registra las cantidades aceptadas y rechazadas.',
                'Identifica el lote y su vencimiento. Si la entrega es parcial, revisa lo que sigue pendiente.',
                'En Trabajo de hoy inicia la tanda, declara porciones útiles y registra sobrantes o merma al cerrar.',
            ]],
            'equipo' => ['Asignar responsabilidades', 'manage', 'cases.team', 'Accesos del equipo', [
                'Abre Accesos del equipo y selecciona la cuenta.',
                'Asigna las responsabilidades que corresponden al puesto y guarda los cambios.',
                'Entrega el acceso por un canal privado. Cada persona gestiona su contraseña desde el candado de la cabecera.',
            ]],
            'contabilidad' => ['Registrar un asiento y consultar el mayor', 'account', 'periods.index', 'Libros y períodos', [
                'Abre el periodo de la fecha contable y selecciona Nueva operación.',
                'Ingresa una referencia única de la operación, vincula el respaldo y registra las líneas del debe y del haber. Guarda el borrador. El número de asiento lo asigna el sistema al publicar.',
                'Para publicar, el debe y el haber tienen que coincidir exactamente. Happy Day bloquea la publicación incluso si el descuadre es de USD 0.01 y no aplica tolerancias ni redondeo automático. Revisa cuentas e importes contra el respaldo y corrige la causa en el borrador. Si el respaldo no la aclara, deja el asiento como borrador y pide a Contabilidad revisar la operación.',
                'Después de publicar, consulta el efecto en Cuenta T o en Hoja y estados. El diario muestra el asiento con estado Publicado.',
            ]],
            'costos' => ['Revisar costo por porción y merma', 'costRead', 'costs.index', 'Costos por lote', [
                'Abre Costos por lote y elige el lote correspondiente.',
                'Compara costo total, porciones útiles y costo unitario. Revisa materiales, mano de obra y costos indirectos.',
                'En Bitácora y pérdidas comprueba la causa y etapa del descarte antes de atribuirle un ahorro.',
            ]],
            'inversion' => ['Interpretar una comparación de inversión', 'decisionRead', 'investment.compare', 'Comparar alternativas', [
                'Abre una corrida y comprueba el servicio, el horizonte, la TMAR y los respaldos de los supuestos.',
                'El VPN mide el valor neto descontado. La TIR es la tasa que lleva el VPN a cero cuando el flujo admite una interpretación única. El CAUE permite comparar costos anuales de servicio equivalente. B/C divide beneficios presentes entre costos presentes.',
                'Si hay opciones pendientes, revisa qué evidencia falta. Usa la sensibilidad para probar cambios y vuelve a la corrida original para contrastar.',
            ]],
            'informes' => ['Consultar informes y verificación cruzada', 'reportRead', 'reports.index', 'Informes', [
                'Selecciona la corrida correspondiente y revisa las cifras de la aplicación.',
                'La persona revisora registra la memoria independiente, los resultados de control y la evidencia. Si una diferencia supera la tolerancia, debe explicarla.',
                'Un informe verificado requiere completar las condiciones que muestra Informes. El modo defensa presenta un resumen para exponer.',
            ]],
        ];

        return array_filter($temas, fn (array $tema) => Gate::allows($tema[1], $case));
    }
}
