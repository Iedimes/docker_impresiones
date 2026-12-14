<?php

namespace App\Services;

use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

class LibreOfficePdfConverter
{
    public function convert(string $docxPath, string $pdfPath): void
    {
        if (!is_file($docxPath) || !is_readable($docxPath)) {
            throw new RuntimeException("No se puede leer el documento DOCX: {$docxPath}");
        }

        $outputDirectory = dirname($pdfPath);
        if (!is_dir($outputDirectory) && !mkdir($outputDirectory, 0755, true) && !is_dir($outputDirectory)) {
            throw new RuntimeException("No se pudo crear el directorio de salida: {$outputDirectory}");
        }

        $profileDirectory = $this->createTemporaryDirectory(sys_get_temp_dir(), 'lo-profile-');
        $conversionDirectory = null;

        try {
            $conversionDirectory = $this->createTemporaryDirectory($outputDirectory, '.lo-output-');
            $generatedPdf = $conversionDirectory . DIRECTORY_SEPARATOR . pathinfo($docxPath, PATHINFO_FILENAME) . '.pdf';
            $process = new Process([
                $this->findExecutable(),
                '--headless',
                '--nologo',
                '--nodefault',
                '--nofirststartwizard',
                '-env:UserInstallation=' . $this->toFileUri($profileDirectory),
                '--convert-to',
                'pdf',
                '--outdir',
                $conversionDirectory,
                $docxPath,
            ]);
            $process->setTimeout(120);
            $process->run();

            if (!$process->isSuccessful()) {
                $details = trim($process->getErrorOutput() ?: $process->getOutput());
                throw new RuntimeException('LibreOffice no pudo convertir el documento' . ($details ? ": {$details}" : '.'));
            }

            $generatedSize = is_file($generatedPdf) ? filesize($generatedPdf) : false;
            if ($generatedSize === false || $generatedSize === 0) {
                throw new RuntimeException('LibreOffice finalizó sin generar un PDF válido.');
            }

            if (!copy($generatedPdf, $pdfPath)) {
                throw new RuntimeException("No se pudo guardar el PDF: {$pdfPath}");
            }
        } finally {
            if ($conversionDirectory !== null) {
                $this->removeTemporaryDirectory($conversionDirectory);
            }
            $this->removeTemporaryDirectory($profileDirectory);
        }
    }

    private function findExecutable(): string
    {
        $finder = new ExecutableFinder();
        $configuredBinary = config('services.libreoffice.binary');

        if (is_string($configuredBinary) && $configuredBinary !== '') {
            $executable = $finder->find($configuredBinary);
            if ($executable !== null) {
                return $executable;
            }

            throw new RuntimeException("No se encontró LibreOffice en LIBREOFFICE_BINARY: {$configuredBinary}");
        }

        $candidates = match (PHP_OS_FAMILY) {
            'Windows' => [
                'C:\\Program Files\\LibreOffice\\program\\soffice.exe',
                'C:\\Program Files (x86)\\LibreOffice\\program\\soffice.exe',
                'soffice.exe',
                'soffice',
            ],
            'Darwin' => [
                '/Applications/LibreOffice.app/Contents/MacOS/soffice',
                'soffice',
                'libreoffice',
            ],
            default => ['soffice', 'libreoffice'],
        };

        foreach ($candidates as $candidate) {
            $executable = $finder->find($candidate);
            if ($executable !== null) {
                return $executable;
            }
        }

        throw new RuntimeException('No se encontró LibreOffice. Instálelo o configure LIBREOFFICE_BINARY.');
    }

    private function createTemporaryDirectory(string $parent, string $prefix): string
    {
        $temporaryPath = tempnam($parent, $prefix);
        if ($temporaryPath === false) {
            throw new RuntimeException("No se pudo crear un directorio temporal en {$parent}");
        }

        if (!unlink($temporaryPath) || !mkdir($temporaryPath, 0700)) {
            if (is_file($temporaryPath)) {
                unlink($temporaryPath);
            }

            throw new RuntimeException("No se pudo preparar el directorio temporal en {$parent}");
        }

        return $temporaryPath;
    }

    private function toFileUri(string $path): string
    {
        $normalizedPath = str_replace('\\', '/', $path);
        $segments = array_map('rawurlencode', explode('/', $normalizedPath));
        $encodedPath = str_replace('%3A', ':', implode('/', $segments));

        return 'file:///' . ltrim($encodedPath, '/');
    }

    private function removeTemporaryDirectory(string $directory): void
    {
        foreach (new \FilesystemIterator($directory) as $entry) {
            $path = $entry->getPathname();
            if ($entry->isDir() && !$entry->isLink()) {
                $this->removeTemporaryDirectory($path);
            } elseif (!unlink($path)) {
                throw new RuntimeException("No se pudo eliminar el archivo temporal: {$path}");
            }
        }

        if (!rmdir($directory)) {
            throw new RuntimeException("No se pudo eliminar el directorio temporal: {$directory}");
        }
    }
}
