<?php

namespace App\Http\Controllers;

use App\Services\LibreOfficePdfConverter;
use Illuminate\Http\Request;
use App\Subsidio;
use App\Localidad;
use App\Departamento;
use App\Grupo;
use App\Persona;
use App\ManLote;
use Illuminate\Support\Facades\DB;
use ZipArchive;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

class ChetapyiController extends Controller
{

    public function generateCodigo(){
        $secretkey=" ";
        for ($i = 0; $i<8; $i++)
        {
            $secretkey .= mt_rand(0,9);
        }
        return $secretkey;
    }

    public function cargaVariable(){

    }

    public function generateDocx($id,$tipo)
    {

        $postulante = Subsidio::where('CerNro', $id)->first();
        $sat = Persona::where('PerCod', $postulante->CerNucCod)->first();
        $titular = Persona::where('PerCod', $postulante->CerPosCod)->first();
        $CerNro = $postulante->CerPosCod;
        $CerNro = substr($CerNro, 0, strpos($CerNro, ' '));

        $nombre = \Auth::user()->username;

        if ($tipo == 1) {
            $ext="CS";
            switch ($postulante->CerMod) {
                case "AU":
                        $templateProcessor = new \PhpOffice\PhpWord\TemplateProcessor(storage_path('/chetapyi/template/autemplate.docx'));
                break;
                case "PO":
                        $templateProcessor = new \PhpOffice\PhpWord\TemplateProcessor(storage_path('/chetapyi/template/potemplate.docx'));
                break;
                default:
                    //echo "Your favorite color is neither red, blue, nor green!";
                    return "No existe platilla";
            }
        }else{
            $ext="RC";
            $templateProcessor = new \PhpOffice\PhpWord\TemplateProcessor(storage_path('/chetapyi/template/chetapyrecibo.docx'));
        }

        //$ext="CS";



        if ($postulante->CerPin == null || $postulante->CerPin == 0) {

            //$check = Subsidio::where('CerPin', $id)->first();

            $num=$this->generateCodigo();
            $check = Subsidio::where('CerPin', $num)->first();

            for ($i=0; isset($check->CerPin); $i++) {
                $num=$this->generateCodigo();
                $check = Subsidio::where('CerPin', $num)->first();
            }

            $postulante->CerPin = $num;
            $postulante->CerUsuImp = substr($nombre, 0, 10);
            $postulante->save();
        }else {
            $num=$postulante->CerPin;
            $postulante->CerUsuImp = substr($nombre, 0, 10);
            $postulante->save();
        }

        $proyecto=trim($postulante->CerPryCod);

        if ($proyecto == 'K-MR-CT-001') {
            $cabecera = 'LEY N° 6275 – QUE APRUEBA EL MEMORANDO DE ENTENDIMIENTO SOBRE
            LA COOPERACION BILATERAL ENTRE EL GOBIERNO DE LA REPUBLICA DEL PARAGUAY Y
            EL GOBIERNO DE LA REPUBLICA DE CHINA (TAIWÁN)';

            // Eliminar saltos de línea y normalizar espacios
            $cabecera = preg_replace('/\s+/', ' ', $cabecera);

            // Usar setValue para pasar el texto limpio al marcador
            $templateProcessor->setValue('CAMPO1111', $cabecera);

        } else {
            $cabecera = 'LEY N° 5175/14 – APROBACIÓN DE LA DONACIÓN DE LA REPUBLICA
            DE CHINA (TAIWÁN)';

            // Eliminar saltos de línea y normalizar espacios
            $cabecera = preg_replace('/\s+/', ' ', $cabecera);

            // Usar setValue para pasar el texto limpio al marcador
            $templateProcessor->setValue('CAMPO1111', $cabecera);
        }

        if ($titular->PerSexo == 'M') {
            $templateProcessor->setValue('CAMPO11', ' al Señor '.rtrim($postulante->CerposNom));
        } else {
            $templateProcessor->setValue('CAMPO11', ' a la Señora '.rtrim($postulante->CerposNom));
        }

        $templateProcessor->setValue('CAMPO111', rtrim($postulante->CerposNom));

        if($postulante->CerMod == "CV"){

        }else{
            $report = Grupo::where('NucCod', '=', $postulante->CerNucCod)
            ->where('GnuCod', '=', $postulante->CerGnuCod)
            ->first();
            //$templateProcessor->setValue('CAMPO23', $report->GnuNom);
        }

        if ((int)$postulante->CerEst == 6) {
            if ((int)$postulante->CerRect2Nr == 0) {
                $templateProcessor->setValue('CAMPO73', 'y rectificado por la Resolución Nº '.$postulante->CerRectNro.' de fecha '.date('d/m/Y', strtotime($postulante->CerRectFec)));
                $templateProcessor->setValue('CAMPO74', '');
            } else {
                $templateProcessor->setValue('CAMPO73', ', rectificados por Resolución Nº '.$postulante->CerRectNro.' de fecha '.
                date('d/m/Y', strtotime($postulante->CerRectFec)).
                ' y Resolución Nº '.
                $postulante->CerRect2Nr.' de fecha '.date('d/m/Y', strtotime($postulante->CerRect2Fe)));
                $templateProcessor->setValue('CAMPO74', '');
            }
        } else {
            $templateProcessor->setValue('CAMPO73', '');
            $templateProcessor->setValue('CAMPO74', '');
        }

        switch ($postulante->CerPlzOrig) {
            case 6:
                $templateProcessor->setValue('CAMPO31', '6 meses (seis)');
                break;
            case 9:
                $templateProcessor->setValue('CAMPO31', '9 meses (nueve)');
                break;
            case 18:
                $templateProcessor->setValue('CAMPO31', '18 meses (diez y ocho)');
                break;
        }
        $templateProcessor->setValue('CAMPO32', date('d/m/Y', strtotime($postulante->CerVig)));
        $templateProcessor->setValue('CAMPO20', $postulante->CerNivCod);
        $templateProcessor->setValue('CAMPO21', number_format($postulante->CerMonUSM,2,',','.'));
        setlocale(LC_ALL,"es_ES");
        $meses = array("Enero","Febrero","Marzo","Abril","Mayo","Junio","Julio","Agosto","Septiembre","Octubre","Noviembre","Diciembre");
        $templateProcessor->setValue('CAMPO27', 'Asunción, '.date('d', strtotime($postulante->CerFeRe)).' de '.$meses[date('m', strtotime($postulante->CerFeRe))-1].
        ' de '.date('Y', strtotime($postulante->CerFeRe)));
        if (empty($postulante->CerObsSub)) {
            $templateProcessor->setValue('CAMPO57', '');
        } else {
            $templateProcessor->setValue('CAMPO57', 'Observación: '.$postulante->CerObsSub);
        }
        if ($postulante->CerEst == 6) {
            $templateProcessor->setValue('CAMPO35', 'Certificado Rectificado, impreso en fecha '.date('d/m/Y'));
        } else {
            $templateProcessor->setValue('CAMPO35', '');
        }
        $templateProcessor->setValue('CAMPO17', rtrim($postulante->CerLla).'/'.rtrim($postulante->CerAno));
        $templateProcessor->setValue('CAMPO18', $postulante->CerReLla);
        $templateProcessor->setValue('CAMPO30', date('d/m/Y', strtotime($postulante->CerReLFe)));

        $templateProcessor->setValue('CAMPO25', $postulante->CerNucNom);
        $templateProcessor->setValue('CAMPO26', $postulante->CerNro);
        $cedula = number_format((int)$postulante->CerPosCod,0,'.','.');
        if ($postulante->CerPosCod <= 150000 ) {
            $templateProcessor->setValue('CAMPO12', 'C.I./CARNET Nº '.$cedula);
        } else {
            $templateProcessor->setValue('CAMPO12', 'C.I. Nº '.$cedula);
        }

        $conyuge = $this->formatConyugeCI($postulante->CerCoCI, $postulante->CerCoNo);

        if ($conyuge['ciRaw'] === '' || $conyuge['ciRaw'] === '0' || $conyuge['nom'] === '' || $conyuge['nom'] === '0') {
            $templateProcessor->setValue('CAMPO33', '');
        } else {
            if ($conyuge['esNumerico'] && (int)$conyuge['ciRaw'] <= 150000) {
                $templateProcessor->setValue('CAMPO33', 'y su cónyuge (pareja) '.rtrim($conyuge['nom']).', con C.I./CARNET Nº '.$conyuge['formatted']);
            } else {
                $templateProcessor->setValue('CAMPO33', 'y su cónyuge (pareja) '.rtrim($conyuge['nom']).', con C.I. Nº '.$conyuge['formatted']);
            }
        }

        $templateProcessor->setValue('CAMPO133', rtrim($conyuge['nom']));
        $templateProcessor->setValue('CAMPO112', 'C.I. Nº '.$conyuge['formatted']);
        $templateProcessor->setValue('CAMPO14', $postulante->CerResNro);
        $templateProcessor->setValue('CAMPO22', number_format($postulante->CerUsm,2,',','.'));
        if ($postulante->CerTipViv == '') {
            $templateProcessor->setValue('CAMPO53', 'VR-2D');
        } else {
            $templateProcessor->setValue('CAMPO53', $postulante->CerTipViv);
        }

        if ($postulante->CerSupViv <= 0) {
            $templateProcessor->setValue('CAMPO54', '43.50');
        } else {
            $templateProcessor->setValue('CAMPO54', $postulante->CerSupViv);
        }
        $ciudad = Localidad::find($postulante->CerCiuId);
        if ($postulante->CerCiuId == 0) {

        } else {
            $templateProcessor->setValue('CAMPO42', $ciudad->CiuNom);
        }

        $depto = Departamento::find($postulante->CerDptoId);
        if ($postulante->CerDptoId == 0) {

        } else {
            $templateProcessor->setValue('CAMPO43', $depto->DptoNom);
        }

        //$ubicacion = ManLote::find($postulante->CerPosCod,$postulante->CerPryCod);
        $ubicacion = ManLote::where('SolPerCod', '=', $postulante->CerPosCod)
            ->where('PylCod', '=', $postulante->CerPryCod)
            ->first();

        $templateProcessor->setValue('CAMPO9', $ubicacion->ManCod);
        $templateProcessor->setValue('CAMPO08', $ubicacion->VivLote);



        if ($postulante->CerIndert == '') {
            $templateProcessor->setValue('CAMPO55', '1061/15');
        } else {
            $templateProcessor->setValue('CAMPO55', $postulante->CerIndert);
        }


        $templateProcessor->setValue('CAMPO50', $postulante->CerIdent);
        $templateProcessor->setValue('CAMPO10', date('d/m/Y', strtotime($postulante->CerFeRe)));
        $templateProcessor->setValue('CAMPO56', date('d/m/Y'));
        //$templateProcessor->setValue('CAMPO12', $postulante->CerPosCod);
          // Construir la URL completa
          $num = env('APP_URL').'/verificacion/'.$postulante->CerPin;

          if (!file_exists(storage_path("/chetapyi/impresion/"))) {
              mkdir(storage_path("/chetapyi/impresion/"), 0755, true);
          }

          // Generar el código QR
          QrCode::format('png')->size(200)->margin(0)->generate($num, storage_path("/chetapyi/impresion/".$CerNro.".png"));

          // Insertar la imagen del código QR en el documento
          $templateProcessor->setImageValue('IMAGEN', array(
              'src' => storage_path("/chetapyi/impresion/".$CerNro.".png"),
              // 'size' => array( 150, 140 ) //px
          ));


        $templateProcessor->saveAs(storage_path("/chetapyi/impresion/".$CerNro.".docx"));
        app(LibreOfficePdfConverter::class)->convert(
            storage_path("/chetapyi/impresion/".$CerNro.".docx"),
            storage_path("/chetapyi/impresion/".$ext.substr(rtrim($postulante->CerNro), 5).'_'.$CerNro.".pdf")
        );

        if ($tipo == 99) {
            return response()->download(storage_path("/chetapyi/impresion/".$CerNro.".docx"))->deleteFileAfterSend(true);
        }else{
            return response()->download(storage_path("/chetapyi/impresion/".$ext.substr(rtrim($postulante->CerNro), 5).'_'.$CerNro.".pdf"))->deleteFileAfterSend(true);
        }



    }

    public function generateMasivo(Request $request)
{
    set_time_limit(0);
    ini_set('memory_limit', '512M');

    $s = $request->input('dateid');
    $dt = new \DateTime($s);
    $date = $dt->format('Y-d-m H:i:s.v');

    $projects = Subsidio::where('CerProg', $request->input('progid'))
        ->where('CerResNro', '=', $request->input('resid'))
        ->where('CerFeRe', '=', $date)
        ->orderBy(DB::raw('SUBSTRING(CerNro, 4, 15)'), 'asc')
        ->paginate(15);

    $time = time();
    $name = 'CHETAPYI' . '-' . $request->input('resid') . '-' . $request->input('dateid') . '-' . $time . '.zip';

    $zip = new \ZipArchive;
    $ext = ($request->input('idtipo') == 1) ? "CS" : "RC";

    // Contadores para logging
    $procesados = 0;
    $errores = 0;
    $erroresDetalle = [];

    try {
        $zipPath = storage_path("/chetapyi/impresion/" . $name);

        $directory = dirname($zipPath);
        if (!file_exists($directory)) {
            mkdir($directory, 0755, true);
        }

        if (!is_writable($directory)) {
            throw new \Exception('El directorio no es escribible: ' . $directory);
        }

        if ($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === TRUE) {

            \Log::info("Iniciando generación de " . count($projects) . " certificados CHETAPYI");

            foreach ($projects as $index => $value) {
                try {
                    \Log::info("Procesando certificado " . ($index + 1) . "/" . count($projects) . ": " . $value->CerNro);

                    // Generar el documento
                    $this->generateDocxMulti($value->CerNro, $request->input('idtipo'));

                    $fileName = $ext . substr(rtrim($value->CerNro), 5) . '_' . rtrim($value->CerPosCod) . ".pdf";
                    $filePath = storage_path("/chetapyi/impresion/" . $fileName);

                    // Verificar que el archivo existe y tiene contenido
                    if (file_exists($filePath) && filesize($filePath) > 0) {
                        $zip->addFile($filePath, $fileName);
                        $procesados++;
                        \Log::info("✓ Certificado agregado al ZIP: " . $fileName);
                    } else {
                        $errores++;
                        $erroresDetalle[] = "Archivo no generado o vacío: " . $value->CerNro;
                        \Log::warning("✗ Archivo no existe o está vacío: " . $fileName);
                    }

                    // Liberar memoria cada 10 documentos
                    if (($index + 1) % 10 == 0) {
                        gc_collect_cycles();
                    }

                } catch (\Exception $docError) {
                    $errores++;
                    $mensaje = "Error en certificado " . $value->CerNro . ": " . $docError->getMessage();
                    $erroresDetalle[] = $mensaje;
                    \Log::error($mensaje);
                    continue;
                }
            }

            $zip->close();

            \Log::info("Proceso completado - Procesados: $procesados, Errores: $errores");

            if (count($erroresDetalle) > 0) {
                \Log::warning("Errores detallados: " . implode(" | ", $erroresDetalle));
            }

            // Si no se procesó ningún archivo, devolver error
            if ($procesados == 0) {
                return response()->json([
                    'error' => 'No se pudo generar ningún certificado',
                    'detalles' => $erroresDetalle
                ], 500);
            }

            // Limpiar archivos temporales antes de descargar
            sleep(2);
            $this->limpiarArchivosTemporales(storage_path("/chetapyi/impresion/"));

            return response()->download($zipPath)->deleteFileAfterSend(true);

        } else {
            throw new \Exception('No se pudo crear el archivo ZIP.');
        }

    } catch (\Exception $e) {
        \Log::error("Error crítico al generar el ZIP: " . $e->getMessage());
        return response()->json([
            'error' => 'Error al crear el archivo ZIP.',
            'mensaje' => $e->getMessage(),
            'procesados' => $procesados,
            'errores' => $errores
        ], 500);
    }
}

public function generateDocxMulti($id, $tipo)
{
    $postulante = Subsidio::where('CerNro', $id)->first();

    if (!$postulante) {
        throw new \Exception("No se encontró el postulante con CerNro: $id");
    }

    $sat = Persona::where('PerCod', $postulante->CerNucCod)->first();
    $titular = Persona::where('PerCod', $postulante->CerPosCod)->first();
    $CerNro = $postulante->CerPosCod;
    $CerNro = substr($CerNro, 0, strpos($CerNro, ' ') ?: strlen($CerNro));

    $nombre = \Auth::user()->username;
    $ext = ($tipo == 1) ? "CS" : "RC";

    // Definir rutas de archivos
    $docxPath = storage_path("/chetapyi/impresion/".$CerNro.".docx");
    $qrPath = storage_path("/chetapyi/impresion/".$CerNro.".png");
    $pdfPath = storage_path("/chetapyi/impresion/".$ext.substr(rtrim($postulante->CerNro), 5).'_'.$CerNro.".pdf");

    // IMPORTANTE: Eliminar archivos previos si existen para evitar conflictos
    if (file_exists($docxPath)) {
        $intentos = 0;
        while (file_exists($docxPath) && $intentos < 3) {
            if (@unlink($docxPath)) {
                break;
            }
            $docxPath = storage_path("/chetapyi/impresion/".$CerNro."_".time().".docx");
            $intentos++;
        }
    }

    if (file_exists($qrPath)) {
        @unlink($qrPath);
    }

    // Seleccionar template
    if ($tipo == 1) {
        $templates = [
            'AU' => storage_path('/chetapyi/template/autemplate.docx'),
            'PO' => storage_path('/chetapyi/template/potemplate.docx'),
        ];

        if (!isset($templates[$postulante->CerMod])) {
            throw new \Exception("No existe plantilla para modalidad: " . $postulante->CerMod);
        }

        $templatePath = $templates[$postulante->CerMod];
    } else {
        $templatePath = storage_path('/chetapyi/template/chetapyrecibo.docx');
    }

    if (!file_exists($templatePath)) {
        throw new \Exception("Plantilla no encontrada: " . $templatePath);
    }

    $templateProcessor = new \PhpOffice\PhpWord\TemplateProcessor($templatePath);

    // Generar PIN si no existe
    if ($postulante->CerPin == null || $postulante->CerPin == 0) {
        $num = $this->generateCodigo();
        $check = Subsidio::where('CerPin', $num)->first();

        while ($check) {
            $num = $this->generateCodigo();
            $check = Subsidio::where('CerPin', $num)->first();
        }

        $postulante->CerPin = $num;
        $postulante->CerUsuImp = substr($nombre, 0, 10);
        $postulante->save();
    } else {
        $num = $postulante->CerPin;
        $postulante->CerUsuImp = substr($nombre, 0, 10);
        $postulante->save();
    }

    // CAMPO1111 - Cabecera según proyecto
    $proyecto = trim($postulante->CerPryCod);
    if ($proyecto == 'K-MR-CT-001') {
        $cabecera = 'LEY N° 6275 – QUE APRUEBA EL MEMORANDO DE ENTENDIMIENTO SOBRE LA COOPERACION BILATERAL ENTRE EL GOBIERNO DE LA REPUBLICA DEL PARAGUAY Y EL GOBIERNO DE LA REPUBLICA DE CHINA (TAIWÁN)';
    } else {
        $cabecera = 'LEY N° 5175/14 – APROBACIÓN DE LA DONACIÓN DE LA REPUBLICA DE CHINA (TAIWÁN)';
    }
    $cabecera = preg_replace('/\s+/', ' ', $cabecera);
    $templateProcessor->setValue('CAMPO1111', $cabecera);

    // CAMPO11 y CAMPO111 - Género y nombre
    if (!isset($titular->PerSexo)) {
        $templateProcessor->setValue('CAMPO11', ' al Señor/a '.rtrim($postulante->CerposNom));
    } else {
        $templateProcessor->setValue('CAMPO11',
            ($titular->PerSexo == 'M') ? ' al Señor '.rtrim($postulante->CerposNom) : ' a la Señora '.rtrim($postulante->CerposNom)
        );
    }
    $templateProcessor->setValue('CAMPO111', rtrim($postulante->CerposNom));

    // Grupo
    if ($postulante->CerMod != "CV") {
        $report = Grupo::where('NucCod', $postulante->CerNucCod)
            ->where('GnuCod', $postulante->CerGnuCod)
            ->first();
    }

    // CAMPO73/74 - Rectificaciones
    if ((int)$postulante->CerEst == 6) {
        if ((int)$postulante->CerRect2Nr == 0) {
            $templateProcessor->setValue('CAMPO73', 'y rectificado por la Resolución Nº '.$postulante->CerRectNro.' de fecha '.date('d/m/Y', strtotime($postulante->CerRectFec)));
            $templateProcessor->setValue('CAMPO74', '');
        } else {
            $templateProcessor->setValue('CAMPO73', ', rectificados por Resolución Nº '.$postulante->CerRectNro.' de fecha '.
            date('d/m/Y', strtotime($postulante->CerRectFec)).' y Resolución Nº '.
            $postulante->CerRect2Nr.' de fecha '.date('d/m/Y', strtotime($postulante->CerRect2Fe)));
            $templateProcessor->setValue('CAMPO74', '');
        }
    } else {
        $templateProcessor->setValue('CAMPO73', '');
        $templateProcessor->setValue('CAMPO74', '');
    }

    // CAMPO31 - Plazo
    $plazos = [6 => '6 meses (seis)', 9 => '9 meses (nueve)', 18 => '18 meses (diez y ocho)'];
    $templateProcessor->setValue('CAMPO31', $plazos[$postulante->CerPlzOrig] ?? '');

    // Campos varios
    $templateProcessor->setValue('CAMPO32', date('d/m/Y', strtotime($postulante->CerVig)));
    $templateProcessor->setValue('CAMPO20', $postulante->CerNivCod);
    $templateProcessor->setValue('CAMPO21', number_format($postulante->CerMonUSM, 2, ',', '.'));

    $meses = ["Enero","Febrero","Marzo","Abril","Mayo","Junio","Julio","Agosto","Septiembre","Octubre","Noviembre","Diciembre"];
    $templateProcessor->setValue('CAMPO27', 'Asunción, '.date('d', strtotime($postulante->CerFeRe)).' de '.
        $meses[date('m', strtotime($postulante->CerFeRe))-1].' de '.date('Y', strtotime($postulante->CerFeRe)));

    $templateProcessor->setValue('CAMPO57', empty($postulante->CerObsSub) ? '' : 'Observación: '.$postulante->CerObsSub);
    $templateProcessor->setValue('CAMPO35', ($postulante->CerEst == 6) ? 'Certificado Rectificado, impreso en fecha '.date('d/m/Y') : '');
    $templateProcessor->setValue('CAMPO17', rtrim($postulante->CerLla).'/'.rtrim($postulante->CerAno));
    $templateProcessor->setValue('CAMPO18', $postulante->CerReLla);
    $templateProcessor->setValue('CAMPO30', date('d/m/Y', strtotime($postulante->CerReLFe)));
    $templateProcessor->setValue('CAMPO25', $postulante->CerNucNom);
    $templateProcessor->setValue('CAMPO26', $postulante->CerNro);

    $cedula = number_format((int)$postulante->CerPosCod, 0, '.', '.');
    $templateProcessor->setValue('CAMPO12',
        ($postulante->CerPosCod <= 150000) ? 'C.I./CARNET Nº '.$cedula : 'C.I. Nº '.$cedula
    );

    // CAMPO33 - Cónyuge
    $conyuge = $this->formatConyugeCI($postulante->CerCoCI, $postulante->CerCoNo);

    if ($conyuge['ciRaw'] === '' || $conyuge['ciRaw'] === '0' || $conyuge['nom'] === '' || $conyuge['nom'] === '0') {
        $templateProcessor->setValue('CAMPO33', '');
    } else {
        if ($conyuge['esNumerico'] && (int)$conyuge['ciRaw'] <= 150000) {
            $templateProcessor->setValue('CAMPO33', 'y su cónyuge (pareja) '.rtrim($conyuge['nom']).', con C.I./CARNET Nº '.$conyuge['formatted']);
        } else {
            $templateProcessor->setValue('CAMPO33', 'y su cónyuge (pareja) '.rtrim($conyuge['nom']).', con C.I. Nº '.$conyuge['formatted']);
        }
    }

    $templateProcessor->setValue('CAMPO133', rtrim($conyuge['nom']));
    $templateProcessor->setValue('CAMPO112', 'C.I. Nº '.$conyuge['formatted']);
    $templateProcessor->setValue('CAMPO14', $postulante->CerResNro);
    $templateProcessor->setValue('CAMPO22', number_format($postulante->CerUsm, 2, ',', '.'));
    $templateProcessor->setValue('CAMPO53', empty($postulante->CerTipViv) ? 'VR-2D' : $postulante->CerTipViv);
    $templateProcessor->setValue('CAMPO54', ($postulante->CerSupViv <= 0) ? '43.50' : $postulante->CerSupViv);

    $ciudad = Localidad::find($postulante->CerCiuId);
    $templateProcessor->setValue('CAMPO42', ($postulante->CerCiuId == 0) ? '' : ($ciudad->CiuNom ?? ''));

    $depto = Departamento::find($postulante->CerDptoId);
    $templateProcessor->setValue('CAMPO43', ($postulante->CerDptoId == 0) ? '' : ($depto->DptoNom ?? ''));

    // Ubicación
    $ubicacion = ManLote::where('SolPerCod', $postulante->CerPosCod)
        ->where('PylCod', $postulante->CerPryCod)
        ->first();
    $templateProcessor->setValue('CAMPO9', $ubicacion->ManCod ?? '');
    $templateProcessor->setValue('CAMPO08', $ubicacion->VivLote ?? '');

    $templateProcessor->setValue('CAMPO55', empty($postulante->CerIndert) ? '1061/15' : $postulante->CerIndert);
    $templateProcessor->setValue('CAMPO50', $postulante->CerIdent);
    $templateProcessor->setValue('CAMPO10', date('d/m/Y', strtotime($postulante->CerFeRe)));
    $templateProcessor->setValue('CAMPO56', date('d/m/Y'));

    // Generar QR
    $num = env('APP_URL') . '/verificacion/' . $postulante->CerPin;
    \QrCode::format('png')->size(200)->margin(0)->generate($num, $qrPath);

    if (!file_exists($qrPath)) {
        throw new \Exception("No se pudo generar el código QR");
    }

    $templateProcessor->setImageValue('IMAGEN', ['src' => $qrPath]);

    // Guardar DOCX
    try {
        $templateProcessor->saveAs($docxPath);
    } catch (\Exception $e) {
        \Log::error("Error guardando DOCX para ".$CerNro.": " . $e->getMessage());
        $docxPath = storage_path("/chetapyi/impresion/".$CerNro."_".microtime(true).".docx");
        $templateProcessor->saveAs($docxPath);
    }

    if (!file_exists($docxPath)) {
        throw new \Exception("No se pudo guardar el archivo DOCX");
    }

    try {
        app(LibreOfficePdfConverter::class)->convert($docxPath, $pdfPath);
        \Log::info("✓ PDF generado exitosamente: " . basename($pdfPath));
    } catch (\Throwable $e) {
        \Log::error("LibreOffice PDF error for ".$CerNro.": " . $e->getMessage());
        throw new \RuntimeException("Error al convertir a PDF: " . $e->getMessage(), 0, $e);
    }
}

/**
 * Limpiar archivos temporales (versión privada para uso interno)
 */
private function formatConyugeCI($ci, $nombre)
    {
        $ciRaw = trim($ci);
        $nom = trim($nombre);
        $esNumerico = $ciRaw !== '' && is_numeric($ciRaw);
        $formatted = $esNumerico ? number_format((int)$ciRaw, 0, '.', '.') : $ciRaw;

        return [
            'ciRaw' => $ciRaw,
            'nom' => $nom,
            'esNumerico' => $esNumerico,
            'formatted' => $formatted,
        ];
    }

    private function limpiarArchivosTemporales($directorio)
{
    try {
        $archivos = array_merge(
            glob($directorio . "*.docx"),
            glob($directorio . "*.png")
        );

        $eliminados = 0;
        foreach ($archivos as $archivo) {
            if (@unlink($archivo)) {
                $eliminados++;
            }
        }

        \Log::info("Archivos temporales eliminados: $eliminados");
    } catch (\Exception $e) {
        \Log::warning("Error limpiando temporales: " . $e->getMessage());
    }
}

}
