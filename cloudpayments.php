<?php
/*
 * @package     RadicalMart Package
 * @subpackage  plg_radicalmart_payment_cloudpayments
 * @version     __DEPLOY_VERSION__
 * @author      Delo Design - delo-design.ru
 * @copyright   Copyright (c) 2021 Delo Design. All rights reserved.
 * @license     GNU/GPL license: https://www.gnu.org/copyleft/gpl.html
 * @link        https://delo-design.ru/
 */

defined('_JEXEC') or die;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Http\Http;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Uri\Uri;
use Joomla\Registry\Registry;

class plgRadicalMart_PaymentCloudPayments extends CMSPlugin
{
	/**
	 * Loads the application object.
	 *
	 * @var  CMSApplication
	 *
	 * @since   __DEPLOY_VERSION__
	 */
	protected $app = null;

	/**
	 * Affects constructor behavior.
	 *
	 * @var  boolean
	 *
	 * @since   __DEPLOY_VERSION__
	 */
	protected $autoloadLanguage = true;

	/**
	 * Method to send data for Express confing.
	 *
	 * @return array Express list data.
	 *
	 * @since   __DEPLOY_VERSION__
	 */
	public function onRadicalMartExpressPaymentMethods()
	{
		return array(
			'text'  => Text::_('PLG_RADICALMART_PAYMENT_CLOUDPAYMENTS_EXPRESS_TITLE'),
			'value' => 'cloudpayments'
		);
	}

	/**
	 * Method to create order.
	 *
	 * @param   object    $order   Order data object.
	 * @param   Registry  $params  jAtomS component params.
	 * @param   array     $links   jAtomS plugin links.
	 *
	 * @throws  Exception
	 *
	 * @return  array  Payment redirect data on success.
	 *
	 * @since   __DEPLOY_VERSION__
	 */
	public function onRadicalMartExpressPay($order, $links, $params)
	{
		$result = array(
			'pay_instant' => ($params->get('cloudpayments_pay_instant', 1)),
			'link'        => false,
		);

		$invoiceId       = $order->number;
		$customerReceipt = new stdClass();
		if ((int) $params->get('cloudpayments_taxation_system', -1) !== -1)
		{
			$customerReceipt->taxationSystem = $params->get('cloudpayments_taxation_system', 0);
		}
		if ($params->get('cloudpayments_calculation_place'))
		{
			$customerReceipt->calculationPlace = $params->get('cloudpayments_calculation_place');
		}

		// Prepare products
		$customerReceipt->items = array();
		foreach ($order->products as $product)
		{
			$item                  = new stdClass();
			$item->label           = $product->title;
			$item->price           = $product->order['base'];
			$item->quantity        = $product->order['quantity'];
			$item->amount          = $product->order['sum_final'];
			$item->method          = (int) $params->get('cloudpayments_kassa_method', 0);
			$item->object          = (int) $params->get('cloudpayments_kassa_object', 1);
			$item->measurementUnit = 'шт';
			if ((int) $params->get('cloudpayments_vat', -1) !== -1) $item->vat = $params->get('cloudpayments_vat');

			$customerReceipt->items[] = $item;
		}

		// Prepare amounts
		$amounts                  = new stdClass();
		$amounts->electronic      = $order->total['final'];
		$amounts->advancePayment  = 0;
		$amounts->credit          = 0;
		$amounts->provision       = 0;
		$customerReceipt->amounts = $amounts;

		// Prepare data
		$data = array(
			'Amount'             => $order->total['final'],
			'Currency'           => $params->get('cloudpayments_currency', $order->currency['code']),
			'Description'        => $order->title,
			'InvoiceId'          => $invoiceId,
			'SuccessRedirectUrl' => $links['success'] . '/' . $order->number,
			'FailRedirectUrl'    => $links['error'] . '/' . $order->number,
		);

		// Set contacts
		if (!empty($order->contacts))
		{
			if (!empty($order->contacts['email']))
			{
				$data['Email']          = $order->contacts['email'];
				$data['SendEmail']      = ($params->get('cloudpayments_send_email', 1)) ? true : false;
				$customerReceipt->email = $order->contacts['email'];
			}

			if (!empty($order->contacts['phone']))
			{
				$phone                  = RadicalMartHelperUser::cleanPhone($order->contacts['phone']);
				$data['Phone']          = $phone;
				$data['SendSms']        = ($params->get('cloudpayments_send_sms', 1)) ? true : false;
				$customerReceipt->phone = $phone;
			}
		}

		$cloudPayments                  = new stdClass();
		$cloudPayments->InvoiceId       = $invoiceId;
		$cloudPayments->Type            = 'Income';
		$cloudPayments->Inn             = $params->get('cloudpayments_inn');
		$cloudPayments->customerReceipt = $customerReceipt;

		// Add recent data
		$jsonData                = new stdClass();
		$jsonData->cloudPayments = $cloudPayments;
		$data['JsonData']        = (new Registry($jsonData))->toString('json', array('bitmask' => JSON_UNESCAPED_UNICODE));

		// Create transaction request
		$request        = $this->sendRequest('orders/create', $data, array(
			'userauth'     => $params->get('cloudpayments_public_id'),
			'passwordauth' => $params->get('cloudpayments_api_secret'),
		));
		$result['link'] = $request->get('Model')->Url;

		return $result;
	}

	/**
	 * Method to set order pay status after payment.
	 *
	 * @param   array                           $input   Input data.
	 * @param   RadicalMartExpressModelPayment  $model   RadicalMartExpress model.
	 * @param   Registry                        $params  RadicalMartExpress params.
	 *
	 * @since  __DEPLOY_VERSION__
	 */
	public function onRadicalMartExpressCallback($input, $model, $params)
	{
		// Add logger
		Log::addLogger(array(
			'text_file'         => 'plg_radicalmart_payment_cloudpayments.php',
			'text_entry_format' => "{DATETIME}\t{CLIENTIP}\t{MESSAGE}\t{PRIORITY}"),
			Log::ALL, array('plg_radicalmart_payment_cloudpayments'));

		try
		{
			if (empty($input['TransactionId']))
			{
				throw new Exception(Text::_('PLG_RADICALMART_PAYMENT_CLOUDPAYMENTS_ERROR_TRANSACTION_NOT_FOUND'));
			}

			// Get transaction
			$request      = $this->sendRequest('payments/get', array('TransactionId' => $input['TransactionId']),
				array(
					'userauth'     => $params->get('cloudpayments_public_id'),
					'passwordauth' => $params->get('cloudpayments_api_secret'),
				));
			$requestModel = $request->get('Model');

			// Get order
			if (!$order = $model->getOrder($requestModel->InvoiceId))
			{
				$messages = array();
				foreach ($model->getErrors() as $error)
				{
					$messages[] = ($error instanceof Exception) ? $error->getMessage() : $error;
				}
				if (empty($messages)) $messages[] = Text::_('COM_RADICALMART_EXPRESS_ERROR_ORDER_NOT_FOUND');

				throw new Exception(implode(PHP_EOL, $messages), 404);
			}

			if ($requestModel->Status === 'Completed' && $order->status->id !== 2)
			{
				if (!$model->updateStatus($order->id, 2))
				{
					$messages = array();
					foreach ($model->getErrors() as $error)
					{
						$messages[] = ($error instanceof Exception) ? $error->getMessage() : $error;
					}
					throw new Exception(implode(PHP_EOL, $messages), 500);
				}
			}
		}
		catch (Exception $e)
		{
			Log::add($e->getMessage(), Log::ERROR, 'plg_radicalmart_payment_cloudpayments');

			return $this->setResponse();
		}

		return $this->setResponse();
	}

	/**
	 * Method ot set CloudPayments response.
	 *
	 * @return bool
	 *
	 * @since  __DEPLOY_VERSION__
	 */
	public function setResponse()
	{
		header('Content-Type: application/json');
		echo json_encode(array('code' => 0));
		$this->app->close(200);

		return true;
	}

	/**
	 * Method to send new order notification.
	 *
	 * @param   string    $method  The api method name.
	 * @param   array     $data    Request data.
	 * @param   Registry  $access  jAtomS component params.
	 *
	 * @throws Exception
	 *
	 * @return  Registry  Response data on success.
	 *
	 * @since   __DEPLOY_VERSION__
	 */
	protected function sendRequest($method = null, $data = array(), $access = array())
	{
		if (empty($method)) throw new Exception(Text::_('PLG_RADICALMART_PAYMENT_CLOUDPAYMENTS_ERROR_METHOD_NOT_FOUND'));

		if (!is_array($data)) $data = (new Registry($data))->toArray();

		$url     = 'https://api.cloudpayments.ru/' . $method;
		$data    = json_encode($data);
		$headers = array('Content-Type' => 'application/json');

		$option = new Registry($access);

		$response = (new Http($option))->post($url, $data, $headers, 20);
		if ($response->code !== 200)
		{
			preg_match('#<title>(.*)</title>#', $response->body, $matches);
			$text = (!empty($matches[1])) ? $matches[1] : 'Unknown';
			throw new Exception('CloudPayments: ' . $text, $response->code);
		}
		$response = new Registry($response->body);

		if (!$response->get('Success') && !empty($response->get('Message')))
		{
			throw new Exception('CloudPayments: ' . $response->get('Message'));
		}

		return $response;
	}


	/**
	 * Method to add download key to url
	 *
	 * @param   string  $url      URL of file to download.
	 * @param   array   $headers  Http request headers.
	 *
	 * @since  __DEPLOY_VERSION__
	 */
	public function onRadicalMartInstallerBeforePackageDownload(&$url, &$headers)
	{
		$uri = Uri::getInstance($url);
		if ($uri->getHost() === 'radicalmart.ru' && $uri->getVar('element') === 'plg_radicalmart_payment_cloudpayments')
		{
			$component = (!empty(ComponentHelper::getComponent('com_radicalmart_express')->id)) ?
				'com_radicalmart_express' : 'com_radicalmart';
			$params    = ComponentHelper::getParams($component);


			if ($download_key = $params->get('cloudpayments_product_key', $params->get('product_key')))
			{
				$uri->setVar('download_key', $download_key);
				$url = $uri->toString();
			}
			else
			{
				$this->app->enqueueMessage(Text::_('PLG_RADICALMART_PAYMENT_CLOUDPAYMENTS_ERROR_EMPTY_PRODUCT_KEY'), 'notice');
			}
		}

	}
}