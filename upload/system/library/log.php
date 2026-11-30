<?php
/**
 * @package		OpenCart
 * @author		Daniel Kerr
 * @copyright	Copyright (c) 2005 - 2017, OpenCart, Ltd. (https://www.opencart.com/)
 * @license		https://opensource.org/licenses/GPL-3.0
 * @link		https://www.opencart.com
*/

/**
* Log class
*/
class Log {
	private $handle;
	private $managedPath = '';
	private $repeated = array();
	
	/**
	 * Constructor
	 *
	 * @param	string	$filename
 	*/
	public function __construct($filename, $managedErrorLog = false) {
        $path=DIR_LOGS . $filename;
        if (($managedErrorLog || $filename==='error.log') && class_exists('\CodeCart\Core\ErrorLogRetention') && \CodeCart\Core\ErrorLogRetention::valid($path)) {
            $this->managedPath=$path;
            return;
        }
		$this->handle = @fopen($path, 'a');
	}
	
	/**
     * 
     *
     * @param	string	$message
     */
	public function write($message) {
        $message=print_r($message,true);
        $now=date('Y-m-d H:i:s');
        // Coalesce exact duplicate non-critical PHP messages within this request.
        // New messages and all critical/unknown messages are persisted immediately.
        if ($this->managedPath!=='' && preg_match('/^PHP (Warning|Notice|Deprecated):/i',$message) && strlen($message)<=8192) {
            $key=hash('sha256',$message);
            if (isset($this->repeated[$key])) {
                $this->repeated[$key]['count']++;
                $this->repeated[$key]['last']=$now;
                return;
            }
            if (count($this->repeated)<50) { $this->repeated[$key]=array('message'=>$message,'count'=>0,'first'=>$now,'last'=>$now); }
        }
        $this->append($now.' - '.$message."\n");
    }

    private function append(string $line) {
        if ($this->managedPath!=='') {
            if (!\CodeCart\Core\ErrorLogRetention::append($this->managedPath,$line)) { @error_log(rtrim($line)); }
            return;
        }

		if (is_resource($this->handle)) {
			@fwrite($this->handle, $line);
		} else {
			// Logging must degrade safely. A permissions/disk problem must not turn
			// the original application request into a secondary PHP TypeError.
			@error_log(rtrim($line));
		}
	}
	
	/**
     * 
     *
     */
	public function __destruct() {
        foreach ($this->repeated as $row) {
            if ($row['count']>0) {
                $this->append($row['last'].' - '.$row['message'].' [CodeCart repeated='.$row['count'].'; first='.$row['first'].'; last='.$row['last']."]\n");
            }
        }
		if (is_resource($this->handle)) {
			@fclose($this->handle);
		}
	}
}