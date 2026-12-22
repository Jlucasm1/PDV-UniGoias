<?php

namespace App\Services\RelatorioXlsService;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class GerarRelatorioDeVendasPorPeriodoXlsService
{
    protected $titulo;
    protected $nomeDoArquivo;
    protected $diretorio;
    protected $periodo = [];

    public function setTitulo($titulo)
    {
        $this->titulo = $titulo;
    }

    public function setNomeDoArquivo($nomeDoArquivo)
    {
        $this->nomeDoArquivo = $nomeDoArquivo . '.xlsx';
    }

    public function setPeriodo(array $periodo)
    {
        $this->periodo = $periodo;
    }

    public function setDiretorio($diretorio)
    {
        $this->diretorio = $diretorio;
    }

    public function gerarXsl($vendas)
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setCellValue('A1', "Relatório de vendas por período.{$this->periodo['de']} à {$this->periodo['ate']}");

        $dados = [];
        $dados[] = [
            'Usuário',
            'preço',
            'Quantidade',
            'Total',
            'Meio Pagamento',
            'Hora',
            'Data'
        ];

        foreach ($vendas as $venda) {
            $dados[] = [
                $venda->nomeUsuario,
                ($venda->preco != 0) ? 'R$ ' . number_format($venda->preco, 2, ',', '.') : 'Não consta',
                (!is_null($venda->quantidade)) ? (float) $venda->quantidade : 'Não consta',
                'R$ ' . number_format($venda->valor, 2, ',', '.'),
                $venda->legenda,
                $venda->hora,
                $venda->data
            ];
        }

        # Celula Titulo do Documento
        $spreadsheet->getActiveSheet()->getStyle('A1')->getFont()->setSize(15);

        # Celula Usuários
        $spreadsheet->getActiveSheet()->getColumnDimension('A')->setWidth(25);

        # Celula Valor
        $spreadsheet->getActiveSheet()->getColumnDimension('B')->setAutoSize(true);

        # Celula Tipo de Pagamento
        $spreadsheet->getActiveSheet()->getColumnDimension('C')->setAutoSize(true);

        # Celula Data
        $spreadsheet->getActiveSheet()->getColumnDimension('E')->setAutoSize(true);

        # Usa negito no header da planilha
        $spreadsheet->getActiveSheet()->getStyle('A2:G2')->getFont()->setBold(true);

        # Celula data
        $spreadsheet->getActiveSheet()->getColumnDimension('G')->setWidth(20);

        # Define o estilo do Header
        $header = [
            'font' => [
                'color' => [
                    'rgb' => 'ffffff'
                ],
            ],
            'fill' => [
                'fillType' => FILL::FILL_SOLID,
                'startColor' => [
                    'rgb' => '339999'
                ]
            ],

            'borders' => [
                'outline' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['argb' => '000000'],
                ]
            ]
        ];

        $spreadsheet->getActiveSheet()->getStyle('A2:G2')->applyFromArray($header);
        $sheet->fromArray($dados, NULL, 'A2');

        if (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $this->nomeDoArquivo . '"');
        header('Cache-Control: max-age=0');
        (new Xlsx($spreadsheet))->save('php://output');
        exit;

        //$writer = new Xlsx($spreadsheet);
        // $writer->save('php://output');
        //$writer->save($this->diretorio.'/'.$this->nomeDoArquivo);
    }
}
