<?php
declare(strict_types=1);

use App\Controller\AuthController;
use App\Controller\HomeController;
use App\Controller\NoteController;
use App\Core\Router;

/** @var Router $router */

$router->get('/', [HomeController::class, 'index']);
$router->get('/api/health', [HomeController::class, 'health']);

$router->get('/api/auth/me', [AuthController::class, 'me']);
$router->post('/auth/demo', [AuthController::class, 'demoLogin']);
$router->post('/auth/logout', [AuthController::class, 'logout']);
$router->get('/auth/google', [AuthController::class, 'googleStart']);
$router->get('/auth/google/callback', [AuthController::class, 'googleCallback']);

$router->get('/api/notes', [NoteController::class, 'index']);
$router->post('/api/notes', [NoteController::class, 'store']);
$router->get('/api/notes/{id}', [NoteController::class, 'show']);
$router->add(['PUT', 'PATCH'], '/api/notes/{id}', [NoteController::class, 'update']);
$router->delete('/api/notes/{id}', [NoteController::class, 'destroy']);
