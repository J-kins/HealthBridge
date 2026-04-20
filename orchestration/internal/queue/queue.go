package queue

type Publisher interface {
	Publish(topic string, payload []byte) error
}
