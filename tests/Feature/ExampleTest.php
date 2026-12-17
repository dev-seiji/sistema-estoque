<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /** O endereço puro leva ao painel (não sobra a página padrão do Laravel). */
    public function test_a_raiz_redireciona_para_o_painel(): void
    {
        $this->get('/')->assertRedirect('/admin');
    }
}
