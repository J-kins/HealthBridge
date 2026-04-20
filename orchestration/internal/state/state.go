package state

type Store interface {
	SaveExecution(id string, status string) error
}
