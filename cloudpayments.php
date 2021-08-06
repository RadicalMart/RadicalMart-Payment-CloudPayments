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
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Http\Http;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Registry\Registry;

class plgRadicalMart_PaymentCloudPayments extends CMSPlugin
{
	/**
	 * Loads the application object.
	 *
	 * @var  CMSApplication
	 *
	 * @since  __DEPLOY_VERSION__
	 */
	protected $app = null;

	/**
	 * Affects constructor behavior.
	 *
	 * @var  boolean
	 *
	 * @since  __DEPLOY_VERSION__
	 */
	protected $autoloadLanguage = true;

	public function onRadicalMartExpressPaymentMethods()
	{
		return array(
			'text'  => Text::_('PLG_RADICALMART_PAYMENT_CLOUDPAYMENTS_EXPRESS_TITLE'),
			'value' => 'cloudpayments'
		);
	}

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
				$phone                  = RadicalMartExpressHelperUser::cleanPhone($order->contacts['phone']);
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
	 * @since  1.0.0
	 */
	protected function sendRequest($method = null, $data = array(), $access = array())
	{
		if (empty($method)) throw new Exception(Text::_('PLG_JATOMS_CLOUDPAYMENTS_ERROR_METHOD_NOT_FOUND'));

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
			throw new Exception($text, $response->code);
		}
		$response = new Registry($response->body);

		if (!$response->get('Success') && !empty($response->get('Message')))
		{
			throw new Exception($response->get('Message'));
		}

		return $response;
	}
}