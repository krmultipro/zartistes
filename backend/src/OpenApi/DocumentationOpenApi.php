<?php

declare(strict_types=1);

namespace App\OpenApi;

use ApiPlatform\OpenApi\Factory\OpenApiFactoryInterface;
use ApiPlatform\OpenApi\Model\Operation;
use ApiPlatform\OpenApi\Model\Parameter;
use ApiPlatform\OpenApi\Model\PathItem;
use ApiPlatform\OpenApi\Model\RequestBody;
use ApiPlatform\OpenApi\OpenApi;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;

// Lexik ajoute la connexion avec la priorité 0. Compléter sa documentation après lui.
#[AsDecorator(decorates: 'api_platform.openapi.factory', priority: -1)]
final readonly class DocumentationOpenApi implements OpenApiFactoryInterface
{
    public function __construct(#[AutowireDecorated] private OpenApiFactoryInterface $fabrique)
    {
    }

    public function __invoke(array $context = []): OpenApi
    {
        $api = ($this->fabrique)($context);
        $routes = $api->getPaths();
        $connexion = $routes->getPath('/api/connexion');
        if ($operation = $connexion?->getPost()) {
            $routes->addPath('/api/connexion', $connexion->withPost($operation
                ->withSummary('Se connecter')
                ->withDescription('Vérifie l’email et le mot de passe, puis renvoie le jeton JWT à utiliser dans **Authorize**.')
            ));
        }

        $routes->addPath('/api/stripe/webhook', new PathItem(post: new Operation(
            operationId: 'stripe_webhook',
            tags: ['Stripe'],
            summary: 'Recevoir une confirmation de paiement Stripe',
            description: 'Vérifie la signature de l’événement envoyé par Stripe en mode test avant de mettre à jour le paiement concerné.',
            security: [],
            parameters: [
                new Parameter(name: 'Stripe-Signature', in: 'header', description: 'Signature du corps de la requête fournie par Stripe.', required: true, schema: ['type' => 'string']),
            ],
            requestBody: new RequestBody(
                description: 'Événement JSON envoyé par Stripe. Les confirmations prises en charge sont checkout.session.completed et payment_intent.succeeded.',
                content: new \ArrayObject(['application/json' => ['schema' => ['type' => 'object']]]),
                required: true,
            ),
            responses: [
                204 => ['description' => 'Événement reçu. Le paiement a été traité si une mise à jour était nécessaire.'],
                400 => ['description' => 'Signature ou événement invalide, ou événement hors mode test.'],
                409 => ['description' => 'Le montant ou la devise ne correspond pas à la proposition.'],
                503 => ['description' => 'Le webhook ou le service de paiement est indisponible.'],
            ],
        )));

        return $api;
    }
}
