<?php

namespace ClarionApp\DownloadManagerBackend\TorrentClients;

class TransmissionClient extends TorrentClientBase
{
    public static $type = "Transmission";
    private $rpc_url;
    private $headers;

    public function __construct($address)
    {
        $this->rpc_url = "http://$address/transmission/rpc";

        @file_get_contents($this->rpc_url);
        $responseHeaders = $http_response_header ?? [];
        foreach($responseHeaders as $line)
        {
            $header = explode(":", $line);
            if(count($header) < 2) continue;
            if($header[0] == "X-Transmission-Session-Id")
            {
                $this->headers = "X-Transmission-Session-Id: ".$header[1]."\r\nContent-type: application/json";
            }
        }
    }

    public function add($torrent)
    {
        $arguments = $this->execute("torrent-add", array("filename"=>$torrent));
        foreach($arguments as $k=>$v) return $v->hashString;
    }

    public function check($hashString)
    {
        $arguments = $this->execute("torrent-get", array("fields"=>["id", "hashString", "status", "magnetLink", "torrentFile"]));
        $torrentList = $arguments->torrents ?? [];
        foreach($torrentList as $torrent)
        {
            if($hashString == $torrent->hashString)
            {
                // 6 == Complete
                if($torrent->status == 6) return true;
            }
        }
        return false;
    }

    public function remove($hashString)
    {
        $arguments = $this->execute("torrent-get", array("fields"=>["id", "hashString", "status", "magnetLink", "torrentFile"]));
        $torrentList = $arguments->torrents ?? [];

        foreach($torrentList as $torrent)
        {
            if($hashString == $torrent->hashString)
            {
                $this->execute("torrent-remove", array("ids"=>[$torrent->id]));
            }
        }
    }

    /**
     * One call in Transmission's own RPC format (`method`, `arguments`;
     * the reply is `result: "success"` with `arguments`). The request must
     * not carry a `jsonrpc` member: Transmission 4.1 and later read such a
     * request as JSON-RPC 2.0, whose methods are named differently
     * (`torrent_get`), and answer "Method not found".
     *
     * @return \stdClass the reply's `arguments`
     * @throws \RuntimeException when the daemon does not answer or refuses the call
     */
    private function execute($method, $args)
    {
        $req = new \stdClass;
        $req->method = $method;
        $req->arguments = $args;

        $opts = array('http' =>
            array(
                'method'  => 'POST',
                'header'  => $this->headers ?? "Content-type: application/json",
                'content' => json_encode($req),
                'ignore_errors' => true,
                'timeout' => 30,
            )
        );

        $context = stream_context_create($opts);
        $response = @file_get_contents($this->rpc_url, false, $context);
        if($response === false)
        {
            throw new \RuntimeException("Transmission did not answer $method at {$this->rpc_url}.");
        }

        $reply = json_decode($response);
        if(!is_object($reply) || ($reply->result ?? null) !== "success")
        {
            $status = $http_response_header[0] ?? "no status";
            $said = is_object($reply) ? ($reply->result ?? $reply->error->message ?? null) : null;
            $said = is_string($said) ? ": ".substr($said, 0, 200) : "";
            throw new \RuntimeException("Transmission refused $method ($status)$said");
        }

        $arguments = $reply->arguments ?? null;
        return is_object($arguments) ? $arguments : new \stdClass;
    }
}
