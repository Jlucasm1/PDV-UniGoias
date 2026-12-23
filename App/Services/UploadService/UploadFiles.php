<?php
/**
 * This class is used to do the upload of the files to the server
 **--------------------------------------------------------------------------------------------------
 *
 * @var $config :           Array that stores the errors that will be generated
 * @var $file :             Array -  $_FILES containing the name of the file field
 * @var $extensios :        Array - containing the types of files that you want to allow
 * @var $allowedFileSize :  Int Maximum size that you want to allow
 *
 *--------------------------------------------------------------------------------------------------
 *
 * @license http://opensource.org/licenses/gpl-license.php GNU Public License
 * @author Valdiney França <valdiney.2@hotmail.com>
 * @version 0.3
 *
 *--------------------------------------------------------------------------------------------------
 *
 * Message Error.
 * 1 = Error when trying to upload extensions not allowed by the user
 * 2 = Error Beyond the user-defined size Maximum upload
 * 3 = The system can't identify the extension
 * 4 = Error on try to save file in `arquivos/` directory
 *
 *---------------------------------------------------------------------------------------------------
 */

namespace App\Services\UploadService;

class UploadFiles
{
    private $config = [];
    private $file;
    private $extensions = [];
    private $allowedFileSize = 2;
    private $internalErrors;

    # Extensão segura resolvida a partir do conteúdo real do arquivo (não do nome/Content-Type enviado).
    private ?string $safeExtension = null;

    # MIME real => extensão canônica. Só estes tipos são aceitos para imagem.
    private const MIME_PARA_EXTENSAO = [
        'image/png'  => 'png',
        'image/jpeg' => 'jpg',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
    ];

    # The message error it's beginning null
    public function __construct()
    {
        $this->internalErrors["1"] = null;
        $this->internalErrors["2"] = null;
        $this->internalErrors["3"] = null;
        $this->internalErrors["4"] = null;
    }

    # Setting the attributes
    public function file($file)
    {
        $this->file = $file;
    }

    # The name of the folder that you can send the file
    public function folder($folder)
    {
        $this->config["folder"] = $folder;
    }

    # You can pass an array with the extensions of the files
    public function extensions(array $extensions)
    {
        $this->extensions = $extensions;
    }

    /*You can demand a max size to the file that will be uploaded*/
    public function maxSize($fileSize = 4)
    {
        $this->allowedFileSize = $fileSize;
    }

    public function move()
    {
        if ($this->moveFile()) {
            return true;
        }

        return false;
    }

    # Exectute the Move File action

    private function moveFile()
    {
        # A extensão NUNCA vem do nome enviado pelo cliente: é derivada do conteúdo real do arquivo.
        $extensao = $this->safeExtension ?? $this->detectarExtensaoSegura();

        # Sem extensão segura reconhecida, não grava nada (evita salvar .php, .phtml etc.).
        if ($extensao === null) {
            $this->internalErrors["1"] = true;
            return false;
        }

        # Nome imprevisível para não permitir sobrescrita/adivinhação.
        $nomeArquivo = time() . '_' . bin2hex(random_bytes(8)) . '.' . $extensao;
        $pathAndName = $this->config["folder"] . $nomeArquivo;

        $this->config["finalPath"] = $pathAndName;

        # if directory not exists and is not possible to create, then return the error 4
        if (!$this->createFolder()) {
            $this->internalErrors["4"] = true;
            return false;
        }

        return move_uploaded_file($this->file["tmp_name"], $pathAndName);
    }

    /**
     * Descobre a extensão a partir do MIME real do arquivo (finfo), ignorando nome e Content-Type.
     * Retorna null se o tipo não estiver na whitelist ou não for uma das extensões permitidas pelo chamador.
     */
    private function detectarExtensaoSegura(): ?string
    {
        $tmp = $this->file['tmp_name'] ?? '';
        if ($tmp === '' || !is_readable($tmp)) {
            return null;
        }

        $mimeReal = null;
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo !== false) {
                $mimeReal = finfo_file($finfo, $tmp) ?: null;
                finfo_close($finfo);
            }
        }

        # Reforço para imagens: getimagesize confirma que o conteúdo é mesmo uma imagem.
        if ($mimeReal === null) {
            $info = @getimagesize($tmp);
            $mimeReal = $info['mime'] ?? null;
        }

        if ($mimeReal === null || !isset(self::MIME_PARA_EXTENSAO[$mimeReal])) {
            return null;
        }

        $extensao = self::MIME_PARA_EXTENSAO[$mimeReal];

        # Respeita a whitelist de extensões que o chamador declarou (ex.: png/jpg/jpeg/webp).
        $permitidas = array_map('strtolower', $this->extensions);
        $aliasesJpg = ($extensao === 'jpg') ? ['jpg', 'jpeg'] : [$extensao];
        if ($permitidas && !array_intersect($aliasesJpg, $permitidas)) {
            return null;
        }

        $this->safeExtension = $extensao;
        return $extensao;
    }

    # This method create the folder that will be passed like argument for the method sendTo() if the folder no exist

    private function createFolder()
    {
        # Verify if directory exists, if not try to create it and return the result
        if (is_dir($this->config["folder"]) or
            mkdir($this->config["folder"], 0755, true)) {
            return true;
        }
        return false;
    }

    # This method move the files to the folder destination

    public function destinationPath()
    {
        $this->moveFile();
        return $this->config["finalPath"];
    }

    # This method return the final name of the files and your extension

    public function getErrors()
    {
        $this->executeValidations();

        if (!is_null($this->internalErrors["1"])) {
            return 1;
        } elseif (!is_null($this->internalErrors["2"])) {
            return 2;
        } elseif (!is_null($this->internalErrors["3"])) {
            return 3;
        } elseif (!is_null($this->internalErrors["4"])) {
            return 4;
        }
    }

    # This method get status of errors

    private function executeValidations()
    {
        $this->config["fileLength"] = 1024 * 1024 * $this->allowedFileSize;
        $this->config["theExtensions"] = $this->extensions;

        # O tipo é determinado pelo CONTEÚDO real do arquivo (finfo), nunca pelo Content-Type/nome enviados.
        $extensao = $this->detectarExtensaoSegura();

        # Conteúdo não reconhecido como imagem permitida => extensão não suportada.
        if ($extensao === null) {
            $this->internalErrors["1"] = true;
            return false;
        }

        # Verify the max file limit
        if ($this->config["fileLength"] < $this->file["size"]) {
            $this->internalErrors["2"] = true;
            return false;
        }
    }

    # Empty the attributes

    public function __destruct()
    {
        unset($this->file);
        unset($this->config);
        unset($this->extensions);
        $this->allowedFileSize = null;
    }
}
