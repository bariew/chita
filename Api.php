<?php
/**
 * Api class file
 */


namespace bariew\chita;

use GuzzleHttp\Client;

/**
 * Class Api
 * @package bariew\chita
 *
 * @url https://api.chita.co.il/Home/Api
 *
 */
class Api
{
    public $url = 'https://chita-il.com/RunCom.Server/Request.aspx';
    public $token, $number, $logCallback, $error;
    private static $_instance;

    const ERRORS = [
        0 => 'Unknown error ', //Consult the shipping company
        100 => 'Invalid city name ', //P13
        200 => 'Invalid street name ', //P15
        300 => 'Invalid pickup point number (delivery) ', //P35
        400 => 'Invalid pickup point number (return) ', //P34
        500 => 'Shipment ID [...] already exists in shipment [...] ', //P22
        600 => 'Shipment ID [...] already exists in shipment [...] ', //P26
        700 => 'Invalid value in P2 ', //P2
        800 => 'Consignee name not specified ', //P11
        900 => 'Pickup point not found for the specified address. ', //Consult the shipping company
        1000 => 'Pickup point not found - city name after Google validation does not correspond to the specified value. ', //Consult the shipping company
        1200 => 'Specified number of packages in the delivery is not allowed ', //P23
        1300 => 'Specified number of packages in the return is not allowed ', //P9
        1500 => 'Customer account in the shipping company is inactive ', //P1
        1600 => 'No price for specified delivery address in the shipping company system. ', //Consult the shipping company.
        1700 => 'No price for specified shipment/cargo type in the shipping company system ', //P3, P7 Consult the shipping company
        1800 => 'Wrong address ', //Consult the shipping company
    ];

    /**
     * Main instance method
     * @param int $number
     * @param string$token
     * @param callable $logCallback
     * @return static
     */
    public static function instance($number, $token, $logCallback = null)
    {
        if (static::$_instance) {
            return static::$_instance;
        }
        $model = new static();
        $model->number = $number;
        $model->token = $token;
        $model->logCallback = $logCallback;
        return static::$_instance = $model;
    }

    /**
     * Yii framework instance initiation
     * @return static
     */
    public static function yii()
    {
        return static::instance(\Yii::$app->params['cheetah_api']['id'], \Yii::$app->params['cheetah_api']['token'], function ($message, $level) {
            $logger = \Yii::getLogger();
            \Yii::getLogger()->log($message, array_flip([
                $logger::LEVEL_ERROR => 'error',
                $logger::LEVEL_WARNING => 'warning',
                $logger::LEVEL_INFO => 'info',
            ])[$level], 'cheetah_api');
        });
    }

    /**
     * Create a new Shipment
     * @return array
     * @response  ['result' => 'ok', 'task' => 'ws simple ship create answer', 'magic_enter_prog_yn' => 'y', 'magic_return_data_yn' => 'y', 'mydata' =>  [
     *      'shgiya_yn' => 'n', 'message' =>  [ ],
     *      'answer' =>  [ 'ship_create_num' => '46522111', 'customer_number' => '26111', 'ship_num_rand' => '36746522461111', 'distribution_line' => '830', 'distribution_line_desc' => 'desc', 'line_branch' => '8', 'line_branch_desc' => 'desc', 'section' => '3', 'section_desc' => 'desc', 'ship_create_error' =>  [ ], 'ship_create_error_code' =>  [ ], 'distribution_point' =>  [ ], 'name_point' =>  [ ], 'address_point' =>  [ ], 'sorting_area_code' =>  [ ], ],
     * ], ]
     */
    public function create($data)
    {
        $result = $this->request('ship_create_anonymous', array_merge(["-N{$this->number}",], $data));
        return @$result['mydata']['answer']['ship_create_error'] ? $this->log($result['mydata']['answer']['ship_create_error']) : $result;
    }

    /**
     * Cancel a shipment
     * @see CheetahApi::create() response with 'ship_rand_num' value
     * @param integer $ship_rand_num
     * @return array|bool|string
     */
    public function cancel($ship_rand_num)
    {
        return $this->request('bitul_mishloah', ["-A{$ship_rand_num}","-A","-A","-A","-N{$this->number}"]);
    }

    /**
     * Returns pdf label for a shipping package sticker
     * @param integer $ship_create_num
     * @see CheetahApi::create() response with 'ship_create_num' value
     * @return string label PDF file content
     */
    public function label($ship_create_num)
    {
        return $this->request('ship_print_ws', ["-N{$ship_create_num}"]);
    }

    /**
     * Tracks changes in the shipment
     * @param integer $ship_create_num shipment id
     * @see CheetahApi::create() response with 'ship_create_num' value
     * @return array
     */
    public function track($ship_create_num)
    {
        return $this->request('ship_status_xml', ["-N{$ship_create_num}"]);
    }

    /**
     * Get pickup points list
     * @param string $city_name
     * @param null $city_code
     * @return array|\array[][]|bool|string
     */
    public function pickupPointList($city_name = 'all', $city_code = null)
    {
        return $this->request('ship_status_xml', ["-A{$city_name}"]);
    }

    /**
     * @param $method
     * @param array $arguments
     * @return array|string
     * @request https://<host>/RunCom.Server/Request.aspx?APPNAME=run&PRGNAME=ship_create_anonymous&ARGUMENTS=-N<customer number>,-Aasd,-N<shipment type>,-N,-ASome
    Company,-A,-N<cargo type>,-N,-N,-N,-AConsignee Name,-A,-ATelAviv,-A,-Aname,-A25,-A,-A,-A,-A0500000000,-A,-A,-A,-A,-A,-A,-A,-A,-N,-N,-N,-A,-A,-N,-N,-AXML,-A,-A,-N,-Aemail@email.com,-A,-A
     */
    private function request($method, $arguments = [])
    {
        $request = $this->url.'?'.http_build_query(['APPNAME' => 'run', 'PRGNAME' => $method, 'ARGUMENTS' => implode(',', $arguments)]);
        $this->log("Cheetah request {$method}: ".$request, 'info');
        $content = '';
        try {
            $content = (new Client())->get($request, ['headers' => ['Authorization' => "Bearer {$this->token}"]])->getBody()->getContents();
            if (strpos($content, "0") === 0) { // create response
                return $this->log("CheetahApi error1 {$method}: ".@static::ERRORS[preg_replace('/^.+\|(\d+)$/', '$1', $content)], 'error') && false;
            } else if ($method == 'ship_print_ws') { // returns pdf body
                return $content;
            } else if (($method == 'ship_create_anonymous') && (strpos($content, '<') === false)) {
                return ['mydata' => ['answer' => ['ship_create_num' => explode(',', $content)[0], 'ship_num_rand' => 0,]]];
            }
            $result = json_decode(json_encode((array)simplexml_load_string($content, null, LIBXML_NOCDATA)),true);
            if (@$result['Status'] == 'ERROR') { // cancel response
                return $this->log("CheetahApi error2 {$method}: ".@$result['Status_desc'], 'error') && false;
            }
        } catch (\Exception $e) {
            return $this->log("CheetahApi error3 {$method}: ".$e->getMessage(). ' -- ' . $content, 'error') && false;
        }

        return $result;
    }

    /**
     * @param $message
     * @param $level
     * @return false|mixed|null
     * @throws \Exception
     */
    private function log($message, $level = 'error')
    {
        $message = json_decode($message) ? : $message;
        if ($level == 'error') {
            $this->error = $message;
        }
        if ($this->logCallback) {
            return  call_user_func($this->logCallback, $message, $level);
        } else if ($level == 'error') {
            throw new \Exception($message);
        }
        return null;
    }
}