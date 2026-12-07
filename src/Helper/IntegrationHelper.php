<?php
/*
 * @package     RadicalMart Payment CloudPayments Plugin
 * @subpackage  plg_radicalmart_payment_cloudpayments
 * @version     __DEPLOY_VERSION__
 * @author      RadicalMart Team - radicalmart.ru
 * @copyright   Copyright (c) 2026 RadicalMart. All rights reserved.
 * @license     GNU/GPL license: https://www.gnu.org/copyleft/gpl.html
 * @link        https://radicalmart.ru/
 */

namespace Joomla\Plugin\RadicalMartPayment\CloudPayments\Helper;

\defined('_JEXEC') or die;

use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\Model\ModelInterface;
use Joomla\Component\RadicalMart\Administrator\Helper\DebugHelper as RadicalMartDebugHelper;
use Joomla\Component\RadicalMart\Administrator\Helper\ParamsHelper as RadicalMartParamsHelper;
use Joomla\Component\RadicalMart\Administrator\Helper\PriceHelper as RadicalMartPriceHelper;
use Joomla\Component\RadicalMart\Administrator\Helper\UserHelper as RadicalMartUserHelper;
use Joomla\Component\RadicalMart\Administrator\Model\OrderModel as RadicalMartOrderModel;
use Joomla\Component\RadicalMartExpress\Administrator\Helper\DebugHelper as RadicalMartExpressDebugHelper;
use Joomla\Component\RadicalMartExpress\Administrator\Helper\ParamsHelper as RadicalMartExpressParamsHelper;
use Joomla\Component\RadicalMartExpress\Administrator\Helper\PriceHelper as RadicalMartExpressPriceHelper;
use Joomla\Component\RadicalMartExpress\Administrator\Helper\UserHelper as RadicalMartExpressUserHelper;
use Joomla\Component\RadicalMartExpress\Administrator\Model\OrderModel as RadicalMartExpressOrderModel;
use Joomla\Registry\Registry;

class IntegrationHelper
{
	public const RadicalMart = 'com_radicalmart';
	public const RadicalMartExpress = 'com_radicalmart_express';

	/**
	 * Loggers initials cache.
	 *
	 * @var array
	 *
	 * @since __DEPLOY_VERSION__
	 */
	protected static array $_loggers = [];


	/**
	 * Method to get component from form context.
	 *
	 * @param   string|null  $context  Context selector string.
	 *
	 * @return string|bool Component name on success, False on failure.
	 *
	 * @since __DEPLOY_VERSION__
	 */
	public static function getComponentFromContext(?string $context = null): string|bool
	{
		if (empty($context))
		{
			return false;
		}

		if (str_starts_with($context, 'com_radicalmart.'))
		{
			return self::RadicalMart;
		}

		if (str_starts_with($context, 'com_radicalmart_express.'))
		{
			return self::RadicalMartExpress;
		}

		return false;
	}

	/**
	 * Method to get DebugHelper class name.
	 *
	 * @param   string  $component  Component name.  Component name.
	 *
	 * @return string|bool|RadicalMartDebugHelper|RadicalMartExpressDebugHelper Helper class name on success, False on failure.
	 *
	 * @since __DEPLOY_VERSION__
	 */
	public static function getDebugHelper(string $component): bool|string
	{
		if ($component === self::RadicalMart)
		{
			return RadicalMartDebugHelper::class;
		}

		if ($component === self::RadicalMartExpress)
		{
			return RadicalMartExpressDebugHelper::class;
		}

		return false;
	}

	/**
	 * Method to get ParamsHelper class name.
	 *
	 * @param   string  $component  Component name.  Component name.
	 *
	 * @return string|bool|RadicalMartParamsHelper|RadicalMartExpressParamsHelper Helper class name on success, False on failure.
	 *
	 * @since __DEPLOY_VERSION__
	 */
	public static function getParamsHelper(string $component): bool|string
	{
		if ($component === self::RadicalMart)
		{
			return RadicalMartParamsHelper::class;
		}

		if ($component === self::RadicalMartExpress)
		{
			return RadicalMartExpressParamsHelper::class;
		}

		return false;
	}

	/**
	 * Method to get PriceHelper class name.
	 *
	 * @param   string  $component  Component name.  Component name.
	 *
	 * @return string|bool|RadicalMartPriceHelper|RadicalMartExpressPriceHelper Helper class name on success, False on failure.
	 *
	 * @since __DEPLOY_VERSION__
	 */
	public static function getPriceHelper(string $component): bool|string
	{

		if ($component === self::RadicalMart)
		{
			return RadicalMartPriceHelper::class;
		}

		if ($component === self::RadicalMartExpress)
		{
			return RadicalMartExpressPriceHelper::class;
		}

		return false;
	}

	/**
	 * Method to get UserHelper class name.
	 *
	 * @param   string  $component  Component name.  Component name.
	 *
	 * @return string|bool|RadicalMartUserHelper|RadicalMartExpressUserHelper Helper class name on success, False on failure.
	 *
	 * @since __DEPLOY_VERSION__
	 */
	public static function getUserHelper(string $component): bool|string
	{
		if ($component === self::RadicalMart)
		{
			return RadicalMartUserHelper::class;
		}

		if ($component === self::RadicalMartExpress)
		{
			return RadicalMartExpressUserHelper::class;
		}

		return false;
	}

	/**
	 * Method to get component model.
	 *
	 * @param   string  $component  Component name.
	 * @param   string  $name       The name of the model.
	 * @param   string  $prefix     Optional model prefix.
	 * @param   array   $config     Optional configuration array for the model.
	 *
	 * @throws \Exception
	 *
	 * @return ModelInterface|bool Component model object instanse on success, False on failure.
	 *
	 * @since __DEPLOY_VERSION__
	 */
	public static function getModel(string $component, string $name, string $prefix = '',
	                                array  $config = ['ignore_request' => true]): bool|ModelInterface
	{
		/** @var SiteApplication|AdministratorApplication $app */
		$app = Factory::getApplication();
		if ($component === self::RadicalMart)
		{
			$boot = $app->bootComponent('com_radicalmart');
		}
		elseif ($component === self::RadicalMartExpress)
		{
			$boot = $app->bootComponent('com_radicalmart_express');
		}
		else
		{
			return false;
		}

		return $boot->getMVCFactory()->createModel($name, $prefix, $config);
	}

	/**
	 * Method to get Admin order model.
	 *
	 * @param   string  $component  Component name.  Component name.
	 *
	 * @throws \Exception
	 *
	 * @return bool|RadicalMartOrderModel|RadicalMartExpressOrderModel|null Admin order model on success, False or null on failure.
	 *
	 * @since __DEPLOY_VERSION__
	 */
	public static function getOrderModel(string $component): bool|null|RadicalMartOrderModel|RadicalMartExpressOrderModel
	{
		return self::getModel($component, 'Order', 'Administrator');
	}

	/**
	 * Method to add order log.
	 *
	 * @param   string  $component  Component name.  Component name.
	 * @param   int     $order_id   Order id.
	 * @param   string  $action     Action name.
	 * @param   array   $data       Log data.
	 *
	 * @throws \Exception
	 *
	 * @since __DEPLOY_VERSION__
	 */
	public static function addOrderLog(string $component, int $order_id, string $action, array $data): void
	{
		$model = self::getOrderModel($component);
		if (!$model)
		{
			return;
		}

		$model->addLog($order_id, $action, $data);
	}

	/**
	 * Method to log error.
	 *
	 * @param   string       $category  Log category name.
	 * @param   int          $priority  Message priority.
	 * @param   string|null  $message   Message text.
	 * @param   array        $data      Message advanced data.
	 * @param   int          $code      Message code.
	 *
	 * @since __DEPLOY_VERSION__
	 */
	public static function addLog(string  $category, int $priority = Log::INFO,
	                              ?string $message = null, array $data = [], int $code = 0): void
	{
		if (!isset(self::$_loggers[$category]))
		{
			Log::addLogger([
				'text_file'         => $category . '.php',
				'text_entry_format' => "{DATETIME}\t{CLIENTIP}\t{MESSAGE}\t{PRIORITY}"],
				Log::ALL,
				[$category]
			);

			self::$_loggers[$category] = true;
		}

		if (!empty($data))
		{
			$entry = [];
			if (!empty($code))
			{
				$entry['code'] = $code;
			}

			if (!empty($message))
			{
				$entry['message'] = $message;
			}

			$entry['data'] = $data;

			$entry = (new Registry($entry))->toString();
		}

		else
		{
			$entry = (!empty($message)) ? $message : '';
		}


		Log::add($entry, $priority, $category);
	}
}