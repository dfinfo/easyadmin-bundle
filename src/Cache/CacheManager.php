<?php

/*
 * This file is part of the EasyAdminBundle.
 *
 * (c) Javier Eguiluz <javier.eguiluz@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace EasyCorp\Bundle\EasyAdminBundle\Cache;

use Symfony\Component\Cache\Adapter\FilesystemAdapter;

/**
 * It provides a file system based cache exposing methods with the same names
 * as in the PSR-6 Cache standard.
 *
 * Depuis le portage Symfony 5, l'implementation s'appuie sur le composant Cache de
 * Symfony et non plus sur Doctrine\Common\Cache\FilesystemCache, retire en
 * doctrine/cache 2.0 (et paquet abandonne). L'API publique (getItem, hasItem, save)
 * est inchangee : elle renvoie et accepte directement des valeurs, pas des CacheItem.
 */
class CacheManager
{
    /** @var FilesystemAdapter */
    private $pool;

    public function __construct($cacheDir)
    {
        $this->pool = new FilesystemAdapter('', 0, $cacheDir);
    }

    /**
     * @param string $key
     *
     * @return mixed La valeur mise en cache, ou false si absente (comportement
     *               historique de Doctrine\Common\Cache::fetch()).
     */
    public function getItem($key)
    {
        $item = $this->pool->getItem($this->normalizeKey($key));

        return $item->isHit() ? $item->get() : false;
    }

    /**
     * @param string $key
     *
     * @return bool
     */
    public function hasItem($key)
    {
        return $this->pool->hasItem($this->normalizeKey($key));
    }

    /**
     * @param string $key
     * @param mixed  $item
     * @param int    $lifetime
     *
     * @return bool
     */
    public function save($key, $item, $lifetime = 0)
    {
        $cacheItem = $this->pool->getItem($this->normalizeKey($key));
        $cacheItem->set($item);

        if ($lifetime > 0) {
            $cacheItem->expiresAfter($lifetime);
        }

        return $this->pool->save($cacheItem);
    }

    /**
     * PSR-6 interdit les caracteres {}()/\@: dans une cle ; les cles historiques
     * d'EasyAdmin ne les utilisent pas, mais on securise le portage.
     *
     * @param string $key
     *
     * @return string
     */
    private function normalizeKey($key)
    {
        return preg_replace('#[{}()/\\\\@:]#', '_', (string) $key);
    }
}

class_alias('EasyCorp\Bundle\EasyAdminBundle\Cache\CacheManager', 'JavierEguiluz\Bundle\EasyAdminBundle\Cache\CacheManager', false);
