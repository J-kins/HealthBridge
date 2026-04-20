package docker

type Client struct {
	SocketPath string
}

func New(socketPath string) *Client {
	return &Client{SocketPath: socketPath}
}
