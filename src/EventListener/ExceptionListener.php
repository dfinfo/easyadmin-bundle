<?php

/*
 * This file is part of the EasyAdminBundle.
 *
 * (c) Javier Eguiluz <javier.eguiluz@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace EasyCorp\Bundle\EasyAdminBundle\EventListener;

use EasyCorp\Bundle\EasyAdminBundle\Exception\BaseException;
use EasyCorp\Bundle\EasyAdminBundle\Exception\FlattenException;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\EventListener\ErrorListener as BaseErrorListener;
use Twig\Environment;

/**
 * This listener allows to display customized error pages in the production
 * environment.
 *
 * Symfony 5 : hérite d'ErrorListener (HttpKernel\EventListener\ExceptionListener a disparu en 5.0). Il n'est
 * enregistré qu'en prod (EasyAdminExtension le retire en debug) : un conteneur dev ne le compile jamais, d'où
 * l'importance de compiler le conteneur prod (lint:container --env=prod) avant un déploiement.
 *
 * @author Javier Eguiluz <javier.eguiluz@gmail.com>
 * @author Maxime Steinhausser <maxime.steinhausser@gmail.com>
 */
class ExceptionListener extends BaseErrorListener
{
    /** @var Environment */
    private $twig;

    /** @var array */
    private $easyAdminConfig;

    private $currentEntityName;

    public function __construct(Environment $twig, array $easyAdminConfig, $controller, LoggerInterface $logger = null)
    {
        $this->twig = $twig;
        $this->easyAdminConfig = $easyAdminConfig;

        parent::__construct($controller, $logger);
    }

    public function onKernelException(ExceptionEvent $event, string $eventName = null, EventDispatcherInterface $eventDispatcher = null)
    {
        $exception = $event->getThrowable();
        $this->currentEntityName = $event->getRequest()->query->get('entity', null);

        if (!$exception instanceof BaseException) {
            return;
        }

        parent::onKernelException($event, $eventName, $eventDispatcher);
    }

    /**
     * @param FlattenException $exception
     *
     * @return Response
     */
    public function showExceptionPageAction(FlattenException $exception)
    {
        $entityConfig = isset($this->easyAdminConfig['entities'][$this->currentEntityName])
            ? $this->easyAdminConfig['entities'][$this->currentEntityName] : null;
        $exceptionTemplatePath = isset($entityConfig['templates']['exception'])
            ? $entityConfig['templates']['exception']
            : (isset($this->easyAdminConfig['design']['templates']['exception'])
                ? $this->easyAdminConfig['design']['templates']['exception']
                : '@EasyAdmin/default/exception.html.twig');
        $exceptionLayoutTemplatePath = isset($entityConfig['templates']['layout'])
            ? $entityConfig['templates']['layout']
            : (isset($this->easyAdminConfig['design']['templates']['layout'])
                ? $this->easyAdminConfig['design']['templates']['layout']
                : '@EasyAdmin/default/layout.html.twig');

        return new Response($this->twig->render($exceptionTemplatePath, array(
            'exception' => $exception,
            'layout_template_path' => $exceptionLayoutTemplatePath,
        )), $exception->getStatusCode());
    }

    /**
     * {@inheritdoc}
     */
    protected function logException(\Throwable $exception, string $message, string $logLevel = null): void
    {
        if (!$exception instanceof BaseException) {
            parent::logException($exception, $message, $logLevel);

            return;
        }

        if (null !== $this->logger) {
            if ($exception->getStatusCode() >= 500) {
                $this->logger->critical($message, array('exception' => $exception));
            } else {
                $this->logger->error($message, array('exception' => $exception));
            }
        }
    }

    /**
     * {@inheritdoc}
     */
    protected function duplicateRequest(\Throwable $exception, Request $request): Request
    {
        $request = parent::duplicateRequest($exception, $request);
        $request->attributes->set('exception', FlattenException::create($exception));

        return $request;
    }
}

class_alias('EasyCorp\Bundle\EasyAdminBundle\EventListener\ExceptionListener', 'JavierEguiluz\Bundle\EasyAdminBundle\EventListener\ExceptionListener', false);
