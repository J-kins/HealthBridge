package locker

type Locker interface {
	Lock(key string) (bool, error)
	Unlock(key string) error
}
