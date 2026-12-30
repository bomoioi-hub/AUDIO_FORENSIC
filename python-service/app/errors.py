class ServiceError(Exception):
    """Kesalahan yang aman ditampilkan kepada pemanggil."""

    def __init__(self, code: str, message: str, status: int = 422):
        super().__init__(message)
        self.code, self.message, self.status = code, message, status


class JobCancelled(Exception):
    pass


class JobTimeout(Exception):
    pass
