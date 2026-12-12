<?php

// Cada processo expõe apenas as rotas do seu serviço (variável SERVICE).
require __DIR__.'/services/'.config('techstore.service').'.php';
