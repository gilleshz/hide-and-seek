package fr.gshz.hideandseek.domain.model

enum class WeatherMetric(val wireValue: String) {
    Temperature("temperature"),
    Humidity("humidity"),
    Wind("wind"),
    AirQuality("air_quality"),
    RainChance("rain_chance"),
    ;

    companion object {
        fun fromWireValue(value: String): WeatherMetric? = entries.firstOrNull { it.wireValue == value }
    }
}
