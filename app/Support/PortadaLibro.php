<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Guarda la foto de la portada de un libro. La imagen se reduce a un máximo de
 * 800 px y se guarda como JPEG, para que cargue rápido en el portal y en la app.
 */
class PortadaLibro
{
    public const CARPETA = 'portadas';

    /** Disco público: public/portadas se sirve como archivo estático. */
    public const DISCO = 'publico';

    private const LADO_MAXIMO = 800;

    public static function guardar(UploadedFile $archivo): string
    {
        $ruta = self::CARPETA.'/'.Str::uuid().'.jpg';
        $origen = @imagecreatefromstring((string) file_get_contents($archivo->getRealPath()));

        if ($origen === false) {
            // Formato que GD no lee: se guarda tal cual (la validación ya exigió una imagen).
            $ruta = self::CARPETA.'/'.Str::uuid().'.'.$archivo->extension();
            Storage::disk(self::DISCO)->putFileAs(self::CARPETA, $archivo, basename($ruta));

            return $ruta;
        }

        [$ancho, $alto] = [imagesx($origen), imagesy($origen)];
        $escala = min(1, self::LADO_MAXIMO / max($ancho, $alto));
        [$nuevoAncho, $nuevoAlto] = [max(1, (int) round($ancho * $escala)), max(1, (int) round($alto * $escala))];

        $destino = imagecreatetruecolor($nuevoAncho, $nuevoAlto);
        // Fondo blanco para las imágenes PNG o WebP con transparencia.
        imagefill($destino, 0, 0, imagecolorallocate($destino, 255, 255, 255));
        imagecopyresampled($destino, $origen, 0, 0, 0, 0, $nuevoAncho, $nuevoAlto, $ancho, $alto);

        ob_start();
        imagejpeg($destino, null, 85);
        Storage::disk(self::DISCO)->put($ruta, (string) ob_get_clean());

        imagedestroy($origen);
        imagedestroy($destino);

        return $ruta;
    }

    public static function eliminar(?string $ruta): void
    {
        if ($ruta) {
            Storage::disk(self::DISCO)->delete($ruta);
        }
    }
}
